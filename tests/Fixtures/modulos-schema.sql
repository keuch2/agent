-- Modulos de Mister Agent: esquema "modulos" de la base "agentes".
-- Aplicar despues de deploy/agentes-schema.sql, con el usuario agentes:
--   psql -h 127.0.0.1 -U agentes -d agentes -f deploy/modulos-schema.sql
-- Se puede correr de nuevo: solo agrega. No toca las tablas de "public".
--
-- Quien escribe: el portal, la configuracion (rol portal_modulos, limitado a la
-- empresa de app.empresa_id por Row Level Security); n8n, la atencion, siempre
-- por medio de las funciones de este archivo. La empresa nunca la elige n8n: sale
-- del numero de WhatsApp que recibio el mensaje.
--
-- Rol del portal (una vez, como superusuario; despues volver a correr este archivo):
--   CREATE ROLE portal_modulos LOGIN PASSWORD 'CLAVE';
--   GRANT CONNECT ON DATABASE agentes TO portal_modulos;

CREATE SCHEMA IF NOT EXISTS modulos;
REVOKE ALL ON SCHEMA modulos FROM PUBLIC;

-- ------------------------------------------------------------ configuracion

-- Una fila por empresa del portal que alguna vez activo un modulo. Una empresa
-- sin fila, o sin modulos activos, se atiende igual que antes de los modulos.
CREATE TABLE IF NOT EXISTS modulos.empresas (
    id          bigint      PRIMARY KEY,             -- tenants.id del portal
    nombre      text        NOT NULL,
    zona        text        NOT NULL DEFAULT 'America/Asuncion',
    moneda      text        NOT NULL DEFAULT 'PYG',
    actualizado timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS modulos.numeros (
    phone_number_id text        PRIMARY KEY,
    empresa_id      bigint      NOT NULL REFERENCES modulos.empresas (id),
    workflow_id     text,       -- agente que atiende el numero si no esta en AGENTES de "Entrada WhatsApp"
    datos           jsonb       NOT NULL DEFAULT '{}',  -- "Datos del cliente" del agente comun; "instrucciones" se suma al prompt del motor
    actualizado     timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS numeros_empresa_idx ON modulos.numeros (empresa_id);

-- Modulos que existen. "requiere": lista de grupos; de cada grupo tiene que
-- cumplirse al menos uno (otro modulo, o "dato:x"). "campos": lo que se puede
-- configurar, para que el portal arme el formulario ("tipo": entero, numero, texto o si_no;
-- "opcional": un texto que puede quedar vacio).
CREATE TABLE IF NOT EXISTS modulos.catalogo_modulos (
    clave       text    PRIMARY KEY,
    nombre      text    NOT NULL,
    descripcion text    NOT NULL,
    orden       integer NOT NULL,
    requiere    jsonb   NOT NULL DEFAULT '[]',
    campos      jsonb   NOT NULL DEFAULT '[]',
    disponible  boolean NOT NULL DEFAULT false       -- false = todavia no esta hecho: no se puede activar
);
-- "portal": el modulo solo cambia el portal. El agente no se entera: no pasa por el motor por tenerlo.
ALTER TABLE modulos.catalogo_modulos ADD COLUMN IF NOT EXISTS ambito text NOT NULL DEFAULT 'agente';

INSERT INTO modulos.catalogo_modulos (clave, nombre, descripcion, orden, requiere, campos, disponible) VALUES
('mensajes_seguidos', 'Mensajes seguidos', 'Junta los mensajes que una persona manda uno atrás del otro y responde una sola vez.', 10, '[]',
 '[{"clave":"segundos_espera","etiqueta":"Segundos de espera después del último mensaje","tipo":"entero","defecto":8,"min":1,"max":30},
   {"clave":"segundos_maximo","etiqueta":"Espera máxima si la persona sigue escribiendo","tipo":"entero","defecto":30,"min":5,"max":60}]', true),
('audios', 'Audios', 'Transcribe los audios que manda la persona y los atiende como texto. Si un audio no se puede escuchar, le pide que escriba.', 20, '[]',
 '[{"clave":"minutos_maximo","etiqueta":"Duración máxima de un audio, en minutos","tipo":"entero","defecto":5,"min":1,"max":30},
   {"clave":"mensaje_no_entendido","etiqueta":"Mensaje cuando no se puede escuchar el audio","tipo":"texto","defecto":"No pude escuchar tu audio. ¿Me lo escribís, por favor?","max":300}]', true),
('catalogo', 'Catálogo', 'El agente consulta los productos, variantes, precios y stock que carga la empresa, y manda sus fotos o archivos. No informa nada que no esté cargado.', 30,
 '[["dato:productos_cargados"]]', '[]', true),
('calificacion', 'Calificación', 'El agente pide y guarda los datos que la empresa define para cada persona (nombre, tipo de cliente, zona…) y anota si llegó por un anuncio.', 40,
 '[["dato:datos_a_pedir"]]', '[]', true),
('pedidos', 'Pedidos y presupuestos', 'El agente arma el pedido, le muestra el resumen a la persona y lo toma recién cuando lo confirma. Con catálogo usa sus productos y precios; sin catálogo anota lo que se pide, como un presupuesto.', 50, '[]',
 '[{"clave":"nombre","etiqueta":"Cómo se llama (pedido, presupuesto, reserva…)","tipo":"texto","defecto":"pedido","max":30},
   {"clave":"datos_extra","etiqueta":"Qué pedirle a la persona antes de armarlo","tipo":"texto","defecto":"Dirección de entrega y forma de pago","max":200}]', true),
('reparto', 'Reparto entre vendedores', 'Cuando el agente deriva una conversación, la asigna a un vendedor: por las reglas de la empresa (tema, país, datos de la persona), al que ya la atendía o por turno entre los que están en horario. El vendedor recibe el aviso por email y por WhatsApp.', 60,
 '[["dato:vendedores_cargados"]]',
 '[{"clave":"conserva_dias","etiqueta":"Días que una persona conserva su vendedor (0: se reparte siempre)","tipo":"entero","defecto":180,"min":0,"max":3650},
   {"clave":"plantilla","etiqueta":"Plantilla de WhatsApp para avisar al vendedor (vacío: solo email)","tipo":"texto","defecto":"","max":80,"opcional":true},
   {"clave":"idioma","etiqueta":"Idioma de la plantilla","tipo":"texto","defecto":"es","max":10}]', true),
('temas', 'Derivación por tema', 'El agente clasifica cada derivación en un tema de la empresa (ventas, reclamos, soporte…). Cada tema puede tener su email, y las reglas de reparto pueden mandarlo a ciertos vendedores.', 70,
 '[["dato:temas_cargados"]]', '[]', true),
('seguimiento', 'Seguimiento', 'Si la persona deja de responder, el agente le vuelve a escribir en los plazos y con los mensajes que define la empresa: texto libre dentro de las 24 horas y plantilla después. Reemplaza al seguimiento de minutos. Se corta si responde, compra o pide que no le escriban.', 90,
 '[["dato:pasos_de_seguimiento"]]',
 '[{"clave":"hora_desde","etiqueta":"Enviar desde esta hora","tipo":"entero","defecto":8,"min":0,"max":23},
   {"clave":"hora_hasta","etiqueta":"Enviar hasta esta hora","tipo":"entero","defecto":20,"min":1,"max":24},
   {"clave":"limite_diario","etiqueta":"Máximo de mensajes con plantilla por día, por número","tipo":"entero","defecto":250,"min":1,"max":100000}]', true),
('recompra', 'Recompra', 'Cuando pasan los días configurados desde la última compra de una persona, avisa a su vendedor y, si hay una plantilla, también le escribe a la persona.', 100, '[]',
 '[{"clave":"dias","etiqueta":"Días desde la última compra","tipo":"entero","defecto":30,"min":1,"max":3650},
   {"clave":"avisar_vendedor","etiqueta":"Avisar al vendedor de la persona","tipo":"si_no","defecto":true},
   {"clave":"plantilla_cliente","etiqueta":"Plantilla de WhatsApp para escribirle a la persona (vacío: no se le escribe)","tipo":"texto","defecto":"","max":80,"opcional":true},
   {"clave":"idioma","etiqueta":"Idioma de la plantilla","tipo":"texto","defecto":"es","max":10}]', true),
('crm', 'CRM', 'En el portal: el lead cambia de etapa solo cuando el agente lo califica, le toma un pedido o lo deriva; queda el historial de etapas con fecha y autor, y el vendedor marca la venta con su monto.', 80, '[]', '[]', true),
('tablero', 'Tablero de ventas', 'En el Inicio del portal: personas nuevas por país, tipo y origen, lo que hizo cada vendedor, lo que está esperando, y las conversaciones del mes al precio acordado. Cada bloque aparece si la empresa tiene el módulo que lo alimenta.', 110, '[]',
 '[{"clave":"precio_conversacion","etiqueta":"Precio por conversación que ve la empresa (0: no se muestra)","tipo":"numero","defecto":0,"min":0,"max":1000000},
   {"clave":"moneda_precio","etiqueta":"Moneda de ese precio","tipo":"texto","defecto":"USD","max":3}]', true)
ON CONFLICT (clave) DO UPDATE SET nombre = EXCLUDED.nombre, descripcion = EXCLUDED.descripcion, orden = EXCLUDED.orden,
    requiere = EXCLUDED.requiere, campos = EXCLUDED.campos, disponible = EXCLUDED.disponible;
UPDATE modulos.catalogo_modulos SET ambito = 'portal' WHERE clave IN ('crm', 'tablero');

-- Catalogo de la empresa. Una fila por articulo que se puede vender: las filas
-- con el mismo "nombre" son variantes de un producto (talle, color, tamaño).
CREATE TABLE IF NOT EXISTS modulos.productos (
    id          bigserial     PRIMARY KEY,
    empresa_id  bigint        NOT NULL REFERENCES modulos.empresas (id),
    codigo      text          NOT NULL,
    nombre      text          NOT NULL,
    variante    text          NOT NULL DEFAULT '',
    descripcion text          NOT NULL DEFAULT '',
    categoria   text          NOT NULL DEFAULT '',
    precio      numeric(14,2),                       -- NULL = sin precio cargado: el agente no lo informa
    stock       integer,                             -- NULL = no se lleva stock
    imagen_url  text,
    archivo_url text,
    activo      boolean       NOT NULL DEFAULT true,
    actualizado timestamptz   NOT NULL DEFAULT now(),
    UNIQUE (empresa_id, codigo)
);

-- Datos que la empresa quiere de cada persona (calificacion).
CREATE TABLE IF NOT EXISTS modulos.campos (
    empresa_id  bigint  NOT NULL REFERENCES modulos.empresas (id),
    clave       text    NOT NULL CHECK (clave ~ '^[a-z][a-z0-9_]{0,39}$'),
    etiqueta    text    NOT NULL,
    tipo        text    NOT NULL DEFAULT 'texto' CHECK (tipo IN ('texto', 'numero', 'opcion', 'si_no')),
    opciones    jsonb   NOT NULL DEFAULT '[]',       -- valores validos si tipo = opcion
    obligatorio boolean NOT NULL DEFAULT false,
    ayuda       text    NOT NULL DEFAULT '',         -- indicacion para el agente
    orden       integer NOT NULL DEFAULT 0,
    activo      boolean NOT NULL DEFAULT true,
    PRIMARY KEY (empresa_id, clave)
);

-- Lo que se sabe de cada persona: sus datos y por donde llego.
CREATE TABLE IF NOT EXISTS modulos.fichas (
    phone_number_id text        NOT NULL,
    telefono        text        NOT NULL,
    empresa_id      bigint      NOT NULL REFERENCES modulos.empresas (id),
    datos           jsonb       NOT NULL DEFAULT '{}',   -- {clave de modulos.campos: valor}
    origen          jsonb,                               -- anuncio o publicacion del primer mensaje (Meta "referral")
    calificado      timestamptz,                         -- cuando quedaron completos los datos obligatorios
    creado          timestamptz NOT NULL DEFAULT now(),
    actualizado     timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (phone_number_id, telefono)
);
CREATE INDEX IF NOT EXISTS fichas_empresa_idx ON modulos.fichas (empresa_id);

-- Fotos y archivos que el agente pidio mandar: salen despues de su respuesta.
CREATE TABLE IF NOT EXISTS modulos.adjuntos (
    id              bigserial   PRIMARY KEY,
    phone_number_id text        NOT NULL,
    telefono        text        NOT NULL,
    empresa_id      bigint      NOT NULL REFERENCES modulos.empresas (id),
    tipo            text        NOT NULL CHECK (tipo IN ('image', 'document')),
    url             text        NOT NULL,
    titulo          text        NOT NULL DEFAULT '',
    creado          timestamptz NOT NULL DEFAULT now(),
    enviado         timestamptz
);
CREATE INDEX IF NOT EXISTS adjuntos_pendientes_idx ON modulos.adjuntos (phone_number_id, telefono) WHERE enviado IS NULL;

-- Pedidos y presupuestos. Nacen como borrador cuando el agente arma el resumen
-- y pasan a confirmado cuando la persona lo acepta. Un borrador por persona.
CREATE TABLE IF NOT EXISTS modulos.pedidos (
    id              bigserial     PRIMARY KEY,
    empresa_id      bigint        NOT NULL REFERENCES modulos.empresas (id),
    phone_number_id text          NOT NULL,
    telefono        text          NOT NULL,
    numero          integer,                             -- correlativo de la empresa, al confirmar
    estado          text          NOT NULL DEFAULT 'borrador' CHECK (estado IN ('borrador', 'confirmado', 'cancelado')),
    total           numeric(14,2),                       -- NULL si algun item no tiene precio
    moneda          text          NOT NULL DEFAULT 'PYG',
    notas           text          NOT NULL DEFAULT '',   -- entrega, pago y lo que la empresa pida
    huella          text          NOT NULL,              -- items normalizados: reconoce un pedido repetido
    creado          timestamptz   NOT NULL DEFAULT now(),
    actualizado     timestamptz   NOT NULL DEFAULT now(),
    confirmado      timestamptz,
    UNIQUE (empresa_id, numero)
);
CREATE UNIQUE INDEX IF NOT EXISTS pedidos_un_borrador_idx ON modulos.pedidos (phone_number_id, telefono) WHERE estado = 'borrador';
CREATE INDEX IF NOT EXISTS pedidos_contacto_idx ON modulos.pedidos (phone_number_id, telefono, id);

CREATE TABLE IF NOT EXISTS modulos.pedido_items (
    id          bigserial     PRIMARY KEY,
    pedido_id   bigint        NOT NULL REFERENCES modulos.pedidos (id) ON DELETE CASCADE,
    empresa_id  bigint        NOT NULL REFERENCES modulos.empresas (id),
    producto_id bigint,                                  -- modulos.productos, si salio del catalogo
    codigo      text,
    descripcion text          NOT NULL,
    cantidad    numeric(12,2) NOT NULL CHECK (cantidad > 0),
    precio      numeric(14,2),                           -- el del catalogo al armar el pedido
    sin_stock   boolean       NOT NULL DEFAULT false     -- el catalogo no tenia esa cantidad: se informa, no se descuenta
);
CREATE INDEX IF NOT EXISTS pedido_items_pedido_idx ON modulos.pedido_items (pedido_id);

-- Vendedores de la empresa, para repartir las conversaciones derivadas.
CREATE TABLE IF NOT EXISTS modulos.vendedores (
    id              bigserial   PRIMARY KEY,
    empresa_id      bigint      NOT NULL REFERENCES modulos.empresas (id),
    nombre          text        NOT NULL,
    email           text,
    whatsapp        text,                            -- solo numeros, con codigo de pais
    horario         jsonb,                           -- {"dias": [1..7, lunes = 1], "desde": "08:00", "hasta": "18:00"}; NULL = siempre
    usuario_id      bigint,                          -- users.id del portal, si entra con su usuario
    activo          boolean     NOT NULL DEFAULT true,
    ultimo_asignado timestamptz,                     -- para repartir por turno
    actualizado     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS vendedores_empresa_idx ON modulos.vendedores (empresa_id);

-- Temas en los que el agente clasifica una derivacion.
CREATE TABLE IF NOT EXISTS modulos.temas (
    empresa_id  bigint  NOT NULL REFERENCES modulos.empresas (id),
    clave       text    NOT NULL CHECK (clave ~ '^[a-z][a-z0-9_]{0,39}$'),
    nombre      text    NOT NULL,
    descripcion text    NOT NULL DEFAULT '',         -- cuando corresponde, para el agente
    email       text,                                -- a quien avisar si no se asigna un vendedor
    orden       integer NOT NULL DEFAULT 0,
    activo      boolean NOT NULL DEFAULT true,
    PRIMARY KEY (empresa_id, clave)
);

-- Reglas de reparto, en orden: la primera que coincide y tiene un vendedor en
-- horario se queda con la conversacion. Una condicion vacia no se mira.
CREATE TABLE IF NOT EXISTS modulos.reglas_reparto (
    id          bigserial PRIMARY KEY,
    empresa_id  bigint    NOT NULL REFERENCES modulos.empresas (id),
    orden       integer   NOT NULL DEFAULT 0,
    nombre      text      NOT NULL,
    tema        text      NOT NULL DEFAULT '',       -- clave de modulos.temas
    pais        text      NOT NULL DEFAULT '',       -- prefijo del telefono: 595, 54…
    campo       text      NOT NULL DEFAULT '',       -- clave de modulos.campos (zona, tipo de cliente…)
    valores     jsonb     NOT NULL DEFAULT '[]',     -- valores de ese dato que coinciden
    vendedores  jsonb     NOT NULL DEFAULT '[]',     -- ids de modulos.vendedores
    activo      boolean   NOT NULL DEFAULT true
);
CREATE INDEX IF NOT EXISTS reglas_reparto_empresa_idx ON modulos.reglas_reparto (empresa_id, orden);

-- Quien atiende a cada persona. Una fila por persona: no hay doble asignacion.
CREATE TABLE IF NOT EXISTS modulos.asignaciones (
    phone_number_id text        NOT NULL,
    telefono        text        NOT NULL,
    empresa_id      bigint      NOT NULL REFERENCES modulos.empresas (id),
    vendedor_id     bigint      NOT NULL REFERENCES modulos.vendedores (id) ON DELETE CASCADE,
    asignado        timestamptz NOT NULL DEFAULT now(),
    veces           integer     NOT NULL DEFAULT 1,
    PRIMARY KEY (phone_number_id, telefono)
);
CREATE INDEX IF NOT EXISTS asignaciones_vendedor_idx ON modulos.asignaciones (vendedor_id);

-- Seguimiento: los pasos que define la empresa y por donde va cada conversacion.
CREATE TABLE IF NOT EXISTS modulos.seguimiento_pasos (
    id          bigserial    PRIMARY KEY,
    empresa_id  bigint       NOT NULL REFERENCES modulos.empresas (id),
    orden       integer      NOT NULL,
    horas       numeric(10,4) NOT NULL CHECK (horas > 0),  -- desde la respuesta del agente (primer paso) o desde el paso anterior
    mensaje     text         NOT NULL,                    -- lo que se manda dentro de las 24 horas, y lo que queda en la conversacion
    plantilla   text         NOT NULL DEFAULT '',         -- plantilla de Meta para despues de las 24 horas; vacia = ahi se corta
    idioma      text         NOT NULL DEFAULT 'es',
    activo      boolean      NOT NULL DEFAULT true
);
CREATE INDEX IF NOT EXISTS seguimiento_pasos_empresa_idx ON modulos.seguimiento_pasos (empresa_id, orden);

CREATE TABLE IF NOT EXISTS modulos.seguimientos (
    phone_number_id text        NOT NULL,
    telefono        text        NOT NULL,
    empresa_id      bigint      NOT NULL REFERENCES modulos.empresas (id),
    desde           timestamptz NOT NULL DEFAULT now(),   -- la respuesta del agente que quedo sin contestar
    paso            integer     NOT NULL DEFAULT 0,       -- orden del ultimo paso enviado
    ultimo          timestamptz,                          -- cuando se envio
    estado          text        NOT NULL DEFAULT 'activo' CHECK (estado IN ('activo', 'terminado', 'detenido')),
    motivo          text,
    PRIMARY KEY (phone_number_id, telefono)
);
CREATE INDEX IF NOT EXISTS seguimientos_activos_idx ON modulos.seguimientos (empresa_id) WHERE estado = 'activo';

-- Personas que pidieron que no les escriban: no reciben seguimientos ni avisos de recompra.
CREATE TABLE IF NOT EXISTS modulos.bajas (
    phone_number_id text        NOT NULL,
    telefono        text        NOT NULL,
    empresa_id      bigint      NOT NULL REFERENCES modulos.empresas (id),
    motivo          text        NOT NULL DEFAULT '',
    creado          timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (phone_number_id, telefono)
);

-- Compras de cada persona, para la recompra: las ventas que marca el vendedor
-- en el portal y el historial que importa la empresa.
CREATE TABLE IF NOT EXISTS modulos.compras (
    id              bigserial   PRIMARY KEY,
    empresa_id      bigint      NOT NULL REFERENCES modulos.empresas (id),
    phone_number_id text        NOT NULL,
    telefono        text        NOT NULL,
    fecha           date        NOT NULL,
    monto           numeric(14,2),
    detalle         text        NOT NULL DEFAULT '',
    origen          text        NOT NULL DEFAULT 'importado',  -- importado o venta
    creado          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (phone_number_id, telefono, fecha, origen, detalle)
);
CREATE INDEX IF NOT EXISTS compras_empresa_idx ON modulos.compras (empresa_id, fecha);

-- Avisos de recompra ya hechos: uno por persona y por compra.
CREATE TABLE IF NOT EXISTS modulos.recompras (
    phone_number_id text        NOT NULL,
    telefono        text        NOT NULL,
    empresa_id      bigint      NOT NULL REFERENCES modulos.empresas (id),
    compra          date        NOT NULL,
    avisado         timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (phone_number_id, telefono, compra)
);

-- Mensajes que salen sin que la persona haya escrito (seguimientos, recompra).
-- Los arma modulos.generar_envios() y los manda el workflow "Envíos programados".
--   pendiente → tomado → enviado | fallido. Uno fallido no se reintenta: mejor uno menos que uno repetido.
CREATE TABLE IF NOT EXISTS modulos.envios (
    id              bigserial   PRIMARY KEY,
    empresa_id      bigint      NOT NULL REFERENCES modulos.empresas (id),
    phone_number_id text        NOT NULL,
    telefono        text        NOT NULL,             -- la persona de la que trata
    tipo            text        NOT NULL,             -- seguimiento, recompra_cliente, recompra_vendedor
    canal           text        NOT NULL CHECK (canal IN ('whatsapp', 'email')),
    destino         text        NOT NULL,             -- telefono o email al que va
    modo            text        NOT NULL DEFAULT 'texto' CHECK (modo IN ('texto', 'plantilla')),
    texto           text        NOT NULL DEFAULT '',
    plantilla       text        NOT NULL DEFAULT '',
    idioma          text        NOT NULL DEFAULT 'es',
    parametros      jsonb       NOT NULL DEFAULT '[]', -- variables del cuerpo de la plantilla
    asunto          text        NOT NULL DEFAULT '',
    datos           jsonb       NOT NULL DEFAULT '{}',
    estado          text        NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente', 'tomado', 'enviado', 'fallido')),
    creado          timestamptz NOT NULL DEFAULT now(),
    enviado         timestamptz,
    error           text
);
CREATE INDEX IF NOT EXISTS envios_pendientes_idx ON modulos.envios (id) WHERE estado IN ('pendiente', 'tomado');
CREATE INDEX IF NOT EXISTS envios_dia_idx ON modulos.envios (phone_number_id, creado);

CREATE TABLE IF NOT EXISTS modulos.modulos_activos (
    empresa_id  bigint      NOT NULL REFERENCES modulos.empresas (id),
    modulo      text        NOT NULL REFERENCES modulos.catalogo_modulos (clave),
    activo      boolean     NOT NULL DEFAULT false,
    config      jsonb       NOT NULL DEFAULT '{}',
    actualizado timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (empresa_id, modulo)
);

-- ----------------------------------------------------------------- atencion

-- Mensajes recibidos de los numeros con modulos. La clave evita atender dos
-- veces el mismo aviso de Meta.
--   pendiente   espera turno      en_proceso  lo esta atendiendo un turno
--   atendido    respondido        clasico     fallo el motor y siguio el agente de siempre
--   fallido     fallo despues de preparar la respuesta (avisa el workflow de error)
--   vencido     quedo sin atender (n8n se reinicio en el medio)
CREATE TABLE IF NOT EXISTS modulos.mensajes (
    id              bigserial   PRIMARY KEY,
    phone_number_id text        NOT NULL,
    wamid           text        NOT NULL,
    empresa_id      bigint      NOT NULL REFERENCES modulos.empresas (id),  -- la que tenia el numero al recibirlo: si el numero cambia de empresa, no se lo lleva
    telefono        text        NOT NULL,            -- telefono, o ID de usuario de Meta (PY.xxx) si no lo muestra
    tipo            text        NOT NULL,
    texto           text        NOT NULL DEFAULT '',
    estado          text        NOT NULL DEFAULT 'pendiente',
    turno           uuid,
    creado          timestamptz NOT NULL DEFAULT now(),
    medio           text,                            -- ID del archivo en Meta, si el mensaje trae uno (audio)
    UNIQUE (phone_number_id, wamid)
);
ALTER TABLE modulos.mensajes ADD COLUMN IF NOT EXISTS medio text;
-- Cuando lo mando la persona, segun Meta. Los avisos pueden llegar desordenados:
-- los mensajes de un turno se juntan en este orden, no en el de llegada.
ALTER TABLE modulos.mensajes ADD COLUMN IF NOT EXISTS enviado timestamptz;
CREATE INDEX IF NOT EXISTS mensajes_contacto_idx ON modulos.mensajes (phone_number_id, telefono, id);
CREATE INDEX IF NOT EXISTS mensajes_turno_idx ON modulos.mensajes (turno);

-- Una conversacion se atiende de a un turno por vez.
CREATE TABLE IF NOT EXISTS modulos.turnos (
    phone_number_id text        NOT NULL,
    telefono        text        NOT NULL,
    turno           uuid        NOT NULL,
    con_salida      boolean     NOT NULL DEFAULT false,  -- ya hay respuesta: si algo falla, no volver a responder
    desde           timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (phone_number_id, telefono)
);

-- ---------------------------------------------------------------- funciones

CREATE OR REPLACE FUNCTION modulos.dato_cumplido(p_empresa bigint, p_dato text) RETURNS boolean
LANGUAGE sql STABLE AS $$
    SELECT CASE p_dato
        WHEN 'productos_cargados' THEN EXISTS (SELECT 1 FROM modulos.productos WHERE empresa_id = p_empresa AND activo)
        WHEN 'datos_a_pedir' THEN EXISTS (SELECT 1 FROM modulos.campos WHERE empresa_id = p_empresa AND activo)
        WHEN 'vendedores_cargados' THEN EXISTS (SELECT 1 FROM modulos.vendedores WHERE empresa_id = p_empresa AND activo)
        WHEN 'pasos_de_seguimiento' THEN EXISTS (SELECT 1 FROM modulos.seguimiento_pasos WHERE empresa_id = p_empresa AND activo)
        WHEN 'temas_cargados' THEN EXISTS (SELECT 1 FROM modulos.temas WHERE empresa_id = p_empresa AND activo)
        ELSE false END
$$;

-- Modulos que de verdad funcionan: activos, terminados y con sus requisitos.
CREATE OR REPLACE FUNCTION modulos.efectivos(p_empresa bigint) RETURNS TABLE (modulo text, config jsonb)
LANGUAGE plpgsql STABLE AS $$
DECLARE
    v_ok text[];
    v_antes integer;
BEGIN
    SELECT coalesce(array_agg(a.modulo), '{}') INTO v_ok
    FROM modulos.modulos_activos a JOIN modulos.catalogo_modulos c ON c.clave = a.modulo
    WHERE a.empresa_id = p_empresa AND a.activo AND c.disponible;
    LOOP
        v_antes := cardinality(v_ok);
        SELECT coalesce(array_agg(c.clave), '{}') INTO v_ok
        FROM modulos.catalogo_modulos c
        WHERE c.clave = ANY (v_ok) AND NOT EXISTS (
            SELECT 1 FROM jsonb_array_elements(c.requiere) g
            WHERE NOT EXISTS (
                SELECT 1 FROM jsonb_array_elements_text(g) r
                WHERE CASE WHEN r LIKE 'dato:%' THEN modulos.dato_cumplido(p_empresa, substr(r, 6)) ELSE r = ANY (v_ok) END));
        EXIT WHEN cardinality(v_ok) = v_antes;
    END LOOP;
    RETURN QUERY SELECT a.modulo, a.config FROM modulos.modulos_activos a WHERE a.empresa_id = p_empresa AND a.modulo = ANY (v_ok);
END $$;

-- Modulos activados que no funcionan porque les falta algo, para avisarlo.
CREATE OR REPLACE FUNCTION modulos.avisos(p_empresa bigint) RETURNS TABLE (modulo text, falta jsonb)
LANGUAGE sql STABLE AS $$
    SELECT a.modulo, c.requiere FROM modulos.modulos_activos a JOIN modulos.catalogo_modulos c ON c.clave = a.modulo
    WHERE a.empresa_id = p_empresa AND a.activo AND a.modulo NOT IN (SELECT e.modulo FROM modulos.efectivos(p_empresa) e)
$$;

-- Lo que un agente necesita saber de su numero. Siempre devuelve un objeto.
CREATE OR REPLACE FUNCTION modulos.consultar(p_numero text) RETURNS jsonb
LANGUAGE sql STABLE AS $$
    SELECT coalesce((
        SELECT jsonb_build_object('empresa_id', n.empresa_id, 'datos', n.datos, 'modulos', m.modulos, 'usa_motor', m.modulos <> '{}')
        FROM modulos.numeros n,
             LATERAL (SELECT coalesce(jsonb_object_agg(e.modulo, e.config), '{}') AS modulos
                      FROM modulos.efectivos(n.empresa_id) e JOIN modulos.catalogo_modulos c ON c.clave = e.modulo AND c.ambito = 'agente') m
        WHERE n.phone_number_id = p_numero
    ), '{"usa_motor": false}')
$$;

-- Anota un mensaje. false = ya estaba (Meta repitio el aviso): no hacer nada.
-- Texto en minusculas y sin acentos, para comparar.
CREATE OR REPLACE FUNCTION modulos.norm(p text) RETURNS text
LANGUAGE sql IMMUTABLE AS $$ SELECT translate(lower(coalesce(p, '')), 'áéíóúüñàèìòùâêîôûãõç', 'aeiouunaeiouaeiouaoc') $$;

-- ¿El mensaje pide que no le escriban mas? Solo frases inequivocas.
CREATE OR REPLACE FUNCTION modulos.pide_baja(p_texto text) RETURNS boolean
LANGUAGE sql IMMUTABLE AS $$
    SELECT trim(modulos.norm(p_texto), ' .!') IN ('baja', 'stop', 'darme de baja', 'dar de baja')
        OR modulos.norm(p_texto) ~ '(no me (escriban|escribas|manden|mandes|envien|contacten|molesten) mas|dejen de (escribirme|mandarme|molestar)|no quiero (recibir mas|que me escriban)|quiero darme de baja|denme de baja)'
$$;

-- p_referido: el "referral" de Meta, si el mensaje llego desde un anuncio o una
-- publicacion. Se guarda el primero de cada persona.
DROP FUNCTION IF EXISTS modulos.recibir(text, text, text, text, text);
DROP FUNCTION IF EXISTS modulos.recibir(text, text, text, text, text, text);
DROP FUNCTION IF EXISTS modulos.recibir(text, text, text, text, text, text, text);
CREATE OR REPLACE FUNCTION modulos.recibir(p_numero text, p_telefono text, p_wamid text, p_tipo text, p_texto text,
                                           p_medio text DEFAULT NULL, p_referido text DEFAULT NULL, p_enviado text DEFAULT NULL) RETURNS boolean
LANGUAGE sql AS $$
    WITH origen AS (
        INSERT INTO modulos.fichas (phone_number_id, telefono, empresa_id, origen)
        SELECT n.phone_number_id, p_telefono, n.empresa_id, jsonb_strip_nulls(jsonb_build_object(
                   'tipo', CASE r->>'source_type' WHEN 'ad' THEN 'anuncio' WHEN 'post' THEN 'publicacion' ELSE coalesce(r->>'source_type', 'otro') END,
                   'titulo', left(r->>'headline', 200), 'texto', left(r->>'body', 300), 'url', r->>'source_url', 'id', r->>'source_id', 'clic', r->>'ctwa_clid'))
        FROM modulos.numeros n, (SELECT nullif(p_referido, '')::jsonb AS r) x
        WHERE n.phone_number_id = p_numero AND x.r IS NOT NULL AND jsonb_typeof(x.r) = 'object'
        ON CONFLICT (phone_number_id, telefono) DO UPDATE SET origen = EXCLUDED.origen, actualizado = now() WHERE modulos.fichas.origen IS NULL),
    respondio AS (
        UPDATE modulos.seguimientos SET estado = 'detenido', motivo = 'respondió'
        WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'activo'),
    baja AS (
        INSERT INTO modulos.bajas (phone_number_id, telefono, empresa_id, motivo)
        SELECT n.phone_number_id, p_telefono, n.empresa_id, left(p_texto, 200) FROM modulos.numeros n
        WHERE n.phone_number_id = p_numero AND modulos.pide_baja(p_texto)
        ON CONFLICT DO NOTHING),
    nuevo AS (
        INSERT INTO modulos.mensajes (phone_number_id, wamid, empresa_id, telefono, tipo, texto, medio, enviado)
        SELECT n.phone_number_id, p_wamid, n.empresa_id, p_telefono, p_tipo, coalesce(p_texto, ''), nullif(p_medio, ''),
               CASE WHEN p_enviado ~ '^\d{9,11}$' THEN to_timestamp(p_enviado::bigint) END
        FROM modulos.numeros n WHERE n.phone_number_id = p_numero
        ON CONFLICT (phone_number_id, wamid) DO NOTHING RETURNING 1)
    SELECT EXISTS (SELECT 1 FROM nuevo)
$$;

-- Pide atender la conversacion con todo lo pendiente.
--   {"estado":"mio", turno, texto, tipo, otros, partes}   atenderla ("partes": cada mensaje, en orden)
--   {"estado":"ocupado"}                          hay una respuesta en curso: volver a pedir
--   {"estado":"otro"}                             la atiende la ejecucion de otro mensaje
CREATE OR REPLACE FUNCTION modulos.tomar_turno(p_numero text, p_telefono text, p_wamid text, p_maximo integer) RETURNS jsonb
LANGUAGE plpgsql AS $$
DECLARE
    v_mio modulos.mensajes;
    v_primero timestamptz;
    v_turno uuid := gen_random_uuid();
    v_texto text;
    v_tipo text;
    v_otros jsonb;
    v_partes jsonb;
BEGIN
    PERFORM pg_advisory_xact_lock(hashtextextended(p_numero || ':' || p_telefono, 7301));
    UPDATE modulos.mensajes SET estado = 'vencido'
    WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'pendiente' AND creado < now() - interval '15 minutes';

    SELECT * INTO v_mio FROM modulos.mensajes WHERE phone_number_id = p_numero AND wamid = p_wamid;
    IF v_mio.estado IS DISTINCT FROM 'pendiente' THEN RETURN '{"estado":"otro"}'; END IF;

    SELECT min(creado) INTO v_primero FROM modulos.mensajes
    WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'pendiente';
    IF v_primero > now() - make_interval(secs => p_maximo) AND EXISTS (
        SELECT 1 FROM modulos.mensajes
        WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'pendiente' AND id > v_mio.id)
    THEN RETURN '{"estado":"otro"}'; END IF;  -- lo atiende el mensaje mas nuevo, cuando termine su espera

    -- Un turno abandonado (n8n se reinicio) vence a los 4 minutos.
    INSERT INTO modulos.turnos AS t (phone_number_id, telefono, turno) VALUES (p_numero, p_telefono, v_turno)
    ON CONFLICT (phone_number_id, telefono) DO UPDATE SET turno = v_turno, desde = now(), con_salida = false
    WHERE t.desde < now() - interval '4 minutes';
    IF NOT FOUND THEN RETURN '{"estado":"ocupado"}'; END IF;

    WITH tomados AS (
        UPDATE modulos.mensajes SET estado = 'en_proceso', turno = v_turno
        WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'pendiente' RETURNING id, tipo, texto, medio, coalesce(enviado, creado) AS cuando)
    SELECT string_agg(texto, E'\n' ORDER BY cuando, id) FILTER (WHERE tipo = 'text'),
           CASE WHEN bool_or(tipo = 'text') THEN 'text' ELSE (array_agg(tipo ORDER BY cuando DESC, id DESC))[1] END,
           coalesce(jsonb_agg(tipo ORDER BY cuando, id) FILTER (WHERE tipo <> 'text'), '[]'),
           jsonb_agg(jsonb_build_object('id', id, 'tipo', tipo, 'texto', texto, 'medio', medio) ORDER BY cuando, id)
    INTO v_texto, v_tipo, v_otros, v_partes FROM tomados;
    RETURN jsonb_build_object('estado', 'mio', 'turno', v_turno, 'texto', coalesce(v_texto, ''), 'tipo', v_tipo, 'otros', v_otros, 'partes', v_partes);
END $$;

CREATE OR REPLACE FUNCTION modulos.marcar_salida(p_turno uuid) RETURNS void
LANGUAGE sql AS $$ UPDATE modulos.turnos SET con_salida = true WHERE turno = p_turno $$;

CREATE OR REPLACE FUNCTION modulos.cerrar_turno(p_turno uuid, p_estado text DEFAULT 'atendido') RETURNS void
LANGUAGE plpgsql AS $$
DECLARE t modulos.turnos;
BEGIN
    UPDATE modulos.mensajes SET estado = p_estado WHERE turno = p_turno;
    DELETE FROM modulos.turnos WHERE turno = p_turno RETURNING * INTO t;
    IF FOUND AND p_estado = 'atendido' THEN
        BEGIN
            PERFORM modulos.programar_seguimiento(t.phone_number_id, t.telefono);
        EXCEPTION WHEN OTHERS THEN NULL;   -- el seguimiento nunca frena la atencion
        END;
    END IF;
END $$;

-- Fallo el motor. true = todavia no habia respuesta: que conteste el agente de siempre.
CREATE OR REPLACE FUNCTION modulos.motor_fallo(p_turno uuid, p_workflow text, p_error text) RETURNS boolean
LANGUAGE plpgsql AS $$
DECLARE v_clasico boolean;
BEGIN
    SELECT NOT con_salida INTO v_clasico FROM modulos.turnos WHERE turno = p_turno;
    v_clasico := coalesce(v_clasico, false);
    INSERT INTO public.eventos (workflow_id, phone_number_id, telefono, tipo, datos)
    SELECT p_workflow, phone_number_id, telefono, 'modulos_error', jsonb_build_object('error', left(p_error, 500), 'respondio_clasico', v_clasico)
    FROM modulos.mensajes WHERE turno = p_turno ORDER BY id DESC LIMIT 1;
    PERFORM modulos.cerrar_turno(p_turno, CASE WHEN v_clasico THEN 'clasico' ELSE 'fallido' END);
    RETURN v_clasico;
END $$;

-- ------------------------------------------------------------------- audios

-- ¿Se puede gastar en esta conversacion antes de llegar al agente (transcribir
-- un audio)? No, si la atiende una persona o si la empresa agoto sus creditos:
-- las mismas reglas de "Consultar pausa" y "Consultar créditos".
CREATE OR REPLACE FUNCTION modulos.puede_gastar(p_numero text, p_telefono text) RETURNS boolean
LANGUAGE sql STABLE AS $$
    SELECT NOT EXISTS (SELECT 1 FROM public.pausas WHERE phone_number_id = p_numero AND telefono = p_telefono AND hasta > now())
       AND NOT EXISTS (
           SELECT 1 FROM public.cupos_credito c
           WHERE c.phone_number_id = p_numero AND c.creditos_mes <= coalesce((
               SELECT sum(k.creditos) FROM public.consumos k
               WHERE k.phone_number_id IN (SELECT phone_number_id FROM public.cupos_credito WHERE cupo = c.cupo)
                 AND k.creado >= date_trunc('month', now() AT TIME ZONE c.zona) AT TIME ZONE c.zona), 0))
$$;

-- Guarda lo transcripto y deja un evento por audio: "audio_transcrito" o
-- "audio_fallido". p_resultados: [{"id", "texto", "error", "segundos", "modelo"}].
CREATE OR REPLACE FUNCTION modulos.audios_resultado(p_numero text, p_workflow text, p_resultados jsonb) RETURNS void
LANGUAGE sql AS $$
    WITH r AS (
        SELECT (x->>'id')::bigint AS id, coalesce(x->>'texto', '') AS texto, x - 'id' - 'texto' AS datos
        FROM jsonb_array_elements(p_resultados) x WHERE x->>'id' ~ '^\d+$'),
    guardados AS (
        UPDATE modulos.mensajes m SET texto = r.texto FROM r
        WHERE m.id = r.id AND m.phone_number_id = p_numero AND m.tipo = 'audio' AND r.texto <> '')
    INSERT INTO public.eventos (workflow_id, phone_number_id, telefono, tipo, datos)
    SELECT coalesce(p_workflow, ''), m.phone_number_id, m.telefono,
           CASE WHEN r.texto <> '' THEN 'audio_transcrito' ELSE 'audio_fallido' END, jsonb_strip_nulls(r.datos)
    FROM r JOIN modulos.mensajes m ON m.id = r.id AND m.phone_number_id = p_numero AND m.tipo = 'audio'
$$;

-- ------------------------------------------------------- acciones del agente
-- El agente de una empresa con catalogo o calificacion tiene una herramienta,
-- "Acciones", que llama a modulos.accion(). El numero y el telefono los pone
-- n8n, nunca el modelo: una accion solo ve los datos de la empresa del numero.

CREATE OR REPLACE FUNCTION modulos.precio(p numeric, p_moneda text) RETURNS text
LANGUAGE sql IMMUTABLE AS $$
    SELECT CASE WHEN p IS NULL THEN NULL
                WHEN p_moneda = 'PYG' THEN 'Gs. ' || replace(to_char(round(p), 'FM999,999,999,990'), ',', '.')
                ELSE p_moneda || ' ' || translate(to_char(p, 'FM999,999,999,990.00'), ',.', '.,') END
$$;

-- Productos que coinciden con lo pedido, como texto para el agente. Si nada
-- coincide con todas las palabras, devuelve lo mas parecido y lo dice.
CREATE OR REPLACE FUNCTION modulos.consultar_catalogo(p_empresa bigint, p_busqueda text, p_categoria text DEFAULT '', p_limite integer DEFAULT 8) RETURNS text
LANGUAGE plpgsql STABLE AS $$
DECLARE
    v_moneda text;
    v_palabras text[];
    v_texto text;
    v_grupos integer;
    v_mejor integer;
    v_categorias text;
BEGIN
    SELECT moneda INTO v_moneda FROM modulos.empresas WHERE id = p_empresa;
    SELECT coalesce(array_agg(DISTINCT regexp_replace(w, '(es|s)$', '')), '{}') INTO v_palabras
    FROM regexp_split_to_table(modulos.norm(p_busqueda), '[^a-z0-9]+') w
    WHERE length(w) >= 2 AND w NOT IN ('de', 'del', 'la', 'las', 'el', 'los', 'un', 'una', 'unos', 'unas', 'para', 'con', 'en', 'que', 'hay', 'tienen', 'tenes',
                                       'precio', 'precios', 'cuanto', 'cuesta', 'sale', 'stock', 'producto', 'productos', 'quiero', 'busco', 'por', 'al');
    SELECT string_agg(c, ', ' ORDER BY c) INTO v_categorias
    FROM (SELECT categoria || ' (' || count(*) || ')' AS c FROM modulos.productos WHERE empresa_id = p_empresa AND activo AND categoria <> '' GROUP BY categoria) x;

    WITH p AS (
        SELECT pr.*, (SELECT count(*) FROM unnest(v_palabras) w
                      WHERE modulos.norm(concat_ws(' ', pr.nombre, pr.variante, pr.categoria, pr.codigo, pr.descripcion)) LIKE '%' || w || '%') AS aciertos,
               (SELECT count(*) FROM unnest(v_palabras) w WHERE modulos.norm(pr.nombre) LIKE '%' || w || '%') AS en_nombre
        FROM modulos.productos pr
        WHERE pr.empresa_id = p_empresa AND pr.activo AND (coalesce(p_categoria, '') = '' OR modulos.norm(pr.categoria) = modulos.norm(p_categoria))),
    mejores AS (
        SELECT * FROM p WHERE cardinality(v_palabras) = 0 OR (aciertos > 0 AND aciertos = (SELECT max(aciertos) FROM p))),
    grupos AS (
        SELECT nombre, max(categoria) AS categoria, max(descripcion) AS descripcion, max(en_nombre) AS en_nombre, max(aciertos) AS aciertos,
               string_agg(concat('  - código ', codigo, CASE WHEN variante <> '' THEN ' · ' || variante END,
                                 ' · ' || coalesce(modulos.precio(precio, v_moneda), 'sin precio cargado'),
                                 CASE WHEN stock IS NULL THEN '' WHEN stock <= 0 THEN ' · sin stock' ELSE ' · stock ' || stock END,
                                 CASE WHEN imagen_url IS NOT NULL OR archivo_url IS NOT NULL THEN ' · tiene foto' END), E'\n' ORDER BY variante, codigo) AS items
        FROM (SELECT *, row_number() OVER (PARTITION BY nombre ORDER BY variante, codigo) AS n FROM mejores) m WHERE n <= 30
        GROUP BY nombre),
    elegidos AS (SELECT * FROM grupos ORDER BY en_nombre DESC, nombre LIMIT p_limite)
    SELECT string_agg(concat(nombre, CASE WHEN categoria <> '' THEN ' (' || categoria || ')' END, CASE WHEN descripcion <> '' THEN ': ' || descripcion END, E'\n', items),
                      E'\n' ORDER BY en_nombre DESC, nombre), (SELECT count(*) FROM grupos), max(aciertos)
    INTO v_texto, v_grupos, v_mejor FROM elegidos;

    IF v_texto IS NULL THEN
        RETURN concat('No hay ningún producto cargado que coincida con "', left(p_busqueda, 80), '"', CASE WHEN coalesce(p_categoria, '') <> '' THEN ' en la categoría "' || p_categoria || '"' END,
                      '. No lo inventes: decile a la persona que no lo tenés en el catálogo y ofrecé derivar su consulta.',
                      E'\nCategorías cargadas: ' || v_categorias);
    END IF;
    RETURN concat(
        CASE WHEN cardinality(v_palabras) = 0 AND v_categorias IS NOT NULL THEN 'Categorías: ' || v_categorias || E'\n' END,
        CASE WHEN cardinality(v_palabras) > 0 AND v_mejor < cardinality(v_palabras)
             THEN E'Ningún producto coincide con todo lo pedido. Esto es lo más parecido que hay cargado; lo que no figura acá, no lo hay:\n' END,
        v_texto,
        CASE WHEN v_grupos > p_limite THEN E'\nHay ' || v_grupos - p_limite || ' productos más: hacé una búsqueda más precisa.' END,
        E'\nInformá solo estos datos, tal como figuran.');
END $$;

-- Deja en cola la foto o el archivo de un producto: se manda despues de la respuesta.
CREATE OR REPLACE FUNCTION modulos.enviar_foto(p_empresa bigint, p_numero text, p_telefono text, p_codigo text) RETURNS text
LANGUAGE plpgsql AS $$
DECLARE v modulos.productos;
BEGIN
    SELECT * INTO v FROM modulos.productos
    WHERE empresa_id = p_empresa AND activo AND modulos.norm(codigo) = modulos.norm(trim(p_codigo));
    IF NOT FOUND THEN RETURN 'No hay un producto con ese código. Buscalo antes con consultar_catalogo.'; END IF;
    IF v.imagen_url IS NULL AND v.archivo_url IS NULL THEN RETURN 'Ese producto no tiene foto ni archivo cargado: decíselo a la persona.'; END IF;
    IF (SELECT count(*) FROM modulos.adjuntos WHERE phone_number_id = p_numero AND telefono = p_telefono AND enviado IS NULL) >= 3 THEN
        RETURN 'Ya hay tres fotos por mandar en esta respuesta. Ofrecé mandar las demás después.';
    END IF;
    INSERT INTO modulos.adjuntos (phone_number_id, telefono, empresa_id, tipo, url, titulo)
    SELECT p_numero, p_telefono, p_empresa, x.tipo, x.url, concat_ws(' ', v.nombre, nullif(v.variante, ''))
    FROM (VALUES ('image', v.imagen_url), ('document', v.archivo_url)) x(tipo, url)
    WHERE x.url IS NOT NULL AND NOT EXISTS (
        SELECT 1 FROM modulos.adjuntos a WHERE a.phone_number_id = p_numero AND a.telefono = p_telefono AND a.enviado IS NULL AND a.url = x.url);
    RETURN concat('Listo: ', CASE WHEN v.imagen_url IS NOT NULL THEN 'la foto' ELSE 'el archivo' END, ' de ', v.nombre,
                  ' se manda sola, después de tu respuesta. No escribas ningún enlace.');
END $$;

CREATE OR REPLACE FUNCTION modulos.tomar_adjuntos(p_numero text, p_telefono text) RETURNS TABLE (tipo text, url text, titulo text)
LANGUAGE sql AS $$
    UPDATE modulos.adjuntos a SET enviado = now()
    WHERE a.id IN (SELECT id FROM modulos.adjuntos WHERE phone_number_id = p_numero AND telefono = p_telefono AND enviado IS NULL
                     AND creado > now() - interval '10 minutes' ORDER BY id LIMIT 3)
    RETURNING a.tipo, a.url, a.titulo
$$;

-- Guarda datos de la persona, validados contra modulos.campos. Devuelve que se
-- guardo, que no y que falta, como texto para el agente.
CREATE OR REPLACE FUNCTION modulos.guardar_datos(p_empresa bigint, p_numero text, p_telefono text, p_datos jsonb) RETURNS text
LANGUAGE plpgsql AS $$
DECLARE
    c record;
    v text;
    v_ok jsonb := '{}';
    v_mal text[] := '{}';
    v_faltan text;
    v_antes timestamptz;
BEGIN
    FOR c IN SELECT d.key AS clave, d.value AS valor, k.tipo, k.opciones, k.etiqueta, k.clave IS NOT NULL AS existe
             FROM jsonb_each(p_datos) d LEFT JOIN modulos.campos k ON k.empresa_id = p_empresa AND k.activo AND k.clave = d.key LOOP
        v := trim(c.valor #>> '{}');
        IF NOT c.existe THEN
            v_mal := v_mal || format('%s (no es un dato de la lista)', c.clave);
        ELSIF coalesce(v, '') = '' THEN
            v_mal := v_mal || format('%s (vacío)', c.clave);
        ELSIF c.tipo = 'numero' THEN
            v := replace(replace(v, '.', ''), ',', '.');
            IF v ~ '^-?\d+(\.\d+)?$' THEN v_ok := v_ok || jsonb_build_object(c.clave, v::numeric);
            ELSE v_mal := v_mal || format('%s (tiene que ser un número)', c.clave); END IF;
        ELSIF c.tipo = 'si_no' THEN
            IF modulos.norm(v) IN ('si', 'true', 'yes', '1') THEN v_ok := v_ok || jsonb_build_object(c.clave, true);
            ELSIF modulos.norm(v) IN ('no', 'false', '0') THEN v_ok := v_ok || jsonb_build_object(c.clave, false);
            ELSE v_mal := v_mal || format('%s (tiene que ser sí o no)', c.clave); END IF;
        ELSIF c.tipo = 'opcion' THEN
            SELECT o INTO v FROM jsonb_array_elements_text(c.opciones) o WHERE modulos.norm(o) = modulos.norm(v) LIMIT 1;
            IF FOUND THEN v_ok := v_ok || jsonb_build_object(c.clave, v);
            ELSE v_mal := v_mal || format('%s (tiene que ser una de: %s)', c.clave, (SELECT string_agg(o, ', ') FROM jsonb_array_elements_text(c.opciones) o)); END IF;
        ELSE
            v_ok := v_ok || jsonb_build_object(c.clave, left(v, 300));
        END IF;
    END LOOP;

    SELECT calificado INTO v_antes FROM modulos.fichas WHERE phone_number_id = p_numero AND telefono = p_telefono;
    IF v_ok <> '{}' THEN
        INSERT INTO modulos.fichas (phone_number_id, telefono, empresa_id, datos) VALUES (p_numero, p_telefono, p_empresa, v_ok)
        ON CONFLICT (phone_number_id, telefono) DO UPDATE SET datos = modulos.fichas.datos || EXCLUDED.datos, actualizado = now();
    END IF;
    SELECT string_agg(k.clave, ', ' ORDER BY k.orden, k.clave) INTO v_faltan
    FROM modulos.campos k LEFT JOIN modulos.fichas f ON f.phone_number_id = p_numero AND f.telefono = p_telefono
    WHERE k.empresa_id = p_empresa AND k.activo AND k.obligatorio AND NOT coalesce(f.datos ? k.clave, false);
    IF v_faltan IS NULL AND v_antes IS NULL AND v_ok <> '{}' THEN
        UPDATE modulos.fichas SET calificado = now() WHERE phone_number_id = p_numero AND telefono = p_telefono;
        INSERT INTO public.eventos (workflow_id, phone_number_id, telefono, tipo, datos) VALUES ('', p_numero, p_telefono, 'calificado', '{}');
    END IF;
    RETURN concat_ws(' ',
        CASE WHEN v_ok <> '{}' THEN 'Guardado: ' || (SELECT string_agg(k, ', ') FROM jsonb_object_keys(v_ok) k) || '.' END,
        CASE WHEN cardinality(v_mal) > 0 THEN 'No se guardó: ' || array_to_string(v_mal, '; ') || '.' END,
        CASE WHEN v_ok = '{}' AND cardinality(v_mal) = 0 THEN 'No mandaste ningún dato.' END,
        CASE WHEN v_faltan IS NULL THEN 'Ya están todos los datos obligatorios.' ELSE 'Faltan los obligatorios: ' || v_faltan || '.' END);
END $$;

-- ------------------------------------------------------------------ pedidos

-- El pedido como se le muestra a la persona.
CREATE OR REPLACE FUNCTION modulos.resumen_pedido(p_pedido bigint, p_nombre text DEFAULT 'pedido') RETURNS text
LANGUAGE sql STABLE AS $$
    SELECT concat(
        initcap(left(p_nombre, 1)) || substr(p_nombre, 2), CASE WHEN p.numero IS NOT NULL THEN ' N° ' || p.numero END, E':\n',
        (SELECT string_agg(concat('- ', trim(to_char(i.cantidad, 'FM999999990.##'), '.'), ' × ', i.descripcion,
                    CASE WHEN i.precio IS NOT NULL THEN concat(' — ', modulos.precio(i.precio, p.moneda),
                         CASE WHEN i.cantidad <> 1 THEN ' c/u = ' || modulos.precio(i.precio * i.cantidad, p.moneda) END) END,
                    CASE WHEN i.sin_stock THEN ' (sin stock suficiente cargado: el equipo confirma la disponibilidad)' END), E'\n' ORDER BY i.id)
         FROM modulos.pedido_items i WHERE i.pedido_id = p.id),
        CASE WHEN p.total IS NOT NULL THEN E'\nTotal: ' || modulos.precio(p.total, p.moneda)
             WHEN EXISTS (SELECT 1 FROM modulos.pedido_items i WHERE i.pedido_id = p.id AND i.precio IS NOT NULL) THEN E'\nTotal: a confirmar por el equipo' END,
        CASE WHEN p.notas <> '' THEN E'\nDatos: ' || p.notas END)
    FROM modulos.pedidos p WHERE p.id = p_pedido
$$;

-- Arma (o rearma) el borrador de la persona y devuelve el resumen para mostrarle.
-- p_d: {"items": [{"codigo" | "descripcion", "cantidad"}], "notas", "repetir"}.
CREATE OR REPLACE FUNCTION modulos.armar_pedido(p_empresa bigint, p_numero text, p_telefono text, p_d jsonb) RETURNS text
LANGUAGE plpgsql AS $$
DECLARE
    v_nombre text;
    v_catalogo boolean;
    v_moneda text;
    v_mal text;
    v_huella text;
    v_repetido integer;
    v_id bigint;
BEGIN
    SELECT coalesce(nullif(trim(e.config->>'nombre'), ''), 'pedido') INTO v_nombre FROM modulos.efectivos(p_empresa) e WHERE e.modulo = 'pedidos';
    SELECT EXISTS (SELECT 1 FROM modulos.efectivos(p_empresa) e WHERE e.modulo = 'catalogo') INTO v_catalogo;
    SELECT moneda INTO v_moneda FROM modulos.empresas WHERE id = p_empresa;
    IF jsonb_typeof(p_d->'items') IS DISTINCT FROM 'array' OR jsonb_array_length(p_d->'items') = 0 THEN
        RETURN format('Falta "items": la lista de lo que pide, por ejemplo {"items": [{%s, "cantidad": 2}]}.', CASE WHEN v_catalogo THEN '"codigo": "REM-1"' ELSE '"descripcion": "lo que pide"' END);
    END IF;
    IF jsonb_array_length(p_d->'items') > 50 THEN RETURN 'Son demasiados items para un solo ' || v_nombre || ' (máximo 50). Derivá la consulta a una persona.'; END IF;

    CREATE TEMP TABLE IF NOT EXISTS _items (orden integer, producto_id bigint, codigo text, descripcion text, cantidad numeric, precio numeric, sin_stock boolean, mal text) ON COMMIT DROP;
    TRUNCATE _items;
    INSERT INTO _items
    SELECT x.orden, pr.id, pr.codigo,
           CASE WHEN v_catalogo THEN concat_ws(' ', pr.nombre, nullif(pr.variante, '')) ELSE left(trim(x.i->>'descripcion'), 200) END,
           CASE WHEN x.i->>'cantidad' ~ '^\d+([.,]\d+)?$' THEN replace(x.i->>'cantidad', ',', '.')::numeric WHEN x.i ? 'cantidad' THEN NULL ELSE 1 END,
           pr.precio, false,
           CASE WHEN v_catalogo AND pr.id IS NULL THEN 'no existe el código "' || coalesce(x.i->>'codigo', '') || '"'
                WHEN NOT v_catalogo AND coalesce(trim(x.i->>'descripcion'), '') = '' THEN 'falta la descripción'
           END
    FROM jsonb_array_elements(p_d->'items') WITH ORDINALITY x(i, orden)
    LEFT JOIN modulos.productos pr ON v_catalogo AND pr.empresa_id = p_empresa AND pr.activo AND modulos.norm(pr.codigo) = modulos.norm(trim(x.i->>'codigo'));
    UPDATE _items SET mal = 'la cantidad tiene que ser un número mayor que cero' WHERE mal IS NULL AND (cantidad IS NULL OR cantidad <= 0 OR cantidad > 9999999);
    UPDATE _items t SET sin_stock = true FROM modulos.productos pr WHERE pr.id = t.producto_id AND pr.stock IS NOT NULL AND pr.stock < t.cantidad;

    SELECT string_agg('item ' || orden || ': ' || mal, '; ' ORDER BY orden) INTO v_mal FROM _items WHERE mal IS NOT NULL;
    IF v_mal IS NOT NULL THEN
        RETURN 'No se armó el ' || v_nombre || ': ' || v_mal || '.' || CASE WHEN v_catalogo THEN ' Los códigos salen de consultar_catalogo.' ELSE '' END;
    END IF;

    SELECT md5(string_agg(coalesce(modulos.norm(codigo), modulos.norm(descripcion)) || '×' || cantidad, '|' ORDER BY coalesce(modulos.norm(codigo), modulos.norm(descripcion)))) INTO v_huella FROM _items;
    SELECT numero INTO v_repetido FROM modulos.pedidos
    WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'confirmado' AND huella = v_huella AND confirmado > now() - interval '24 hours'
    ORDER BY id DESC LIMIT 1;
    IF v_repetido IS NOT NULL AND coalesce(p_d->>'repetir', '') NOT IN ('true', '1', 'si', 'sí') THEN
        RETURN format('Esta persona ya tiene tomado un %s igual (N° %s). No lo armes de nuevo: puede ser el mismo. Preguntale si quiere otro igual además de ese; solo si dice que sí, repetí esta acción agregando "repetir": true.', v_nombre, v_repetido);
    END IF;

    DELETE FROM modulos.pedidos WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'borrador';
    INSERT INTO modulos.pedidos (empresa_id, phone_number_id, telefono, moneda, notas, huella, total)
    SELECT p_empresa, p_numero, p_telefono, v_moneda, left(coalesce(trim(p_d->>'notas'), ''), 1000), v_huella,
           CASE WHEN bool_and(precio IS NOT NULL) THEN sum(precio * cantidad) END FROM _items
    RETURNING id INTO v_id;
    INSERT INTO modulos.pedido_items (pedido_id, empresa_id, producto_id, codigo, descripcion, cantidad, precio, sin_stock)
    SELECT v_id, p_empresa, producto_id, codigo, descripcion, cantidad, precio, sin_stock FROM _items ORDER BY orden;

    RETURN concat(E'Resumen para mostrarle a la persona, completo y sin cambiarlo:\n\n', modulos.resumen_pedido(v_id, v_nombre),
                  E'\n\nTodavía NO está tomado. Mostrale el resumen y preguntale si lo confirma. Recién cuando responda que sí, usá confirmar_pedido.');
END $$;

-- Toma el borrador, si la persona respondio despues de verlo. Repetir la
-- confirmacion no crea otro pedido.
CREATE OR REPLACE FUNCTION modulos.confirmar_pedido(p_empresa bigint, p_numero text, p_telefono text) RETURNS text
LANGUAGE plpgsql AS $$
DECLARE
    v_nombre text;
    v modulos.pedidos;
    v_ultimo integer;
BEGIN
    SELECT coalesce(nullif(trim(e.config->>'nombre'), ''), 'pedido') INTO v_nombre FROM modulos.efectivos(p_empresa) e WHERE e.modulo = 'pedidos';
    SELECT * INTO v FROM modulos.pedidos WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'borrador' FOR UPDATE;
    IF NOT FOUND THEN
        SELECT numero INTO v_ultimo FROM modulos.pedidos
        WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'confirmado' AND confirmado > now() - interval '24 hours' ORDER BY id DESC LIMIT 1;
        RETURN CASE WHEN v_ultimo IS NOT NULL THEN format('El %s N° %s ya estaba tomado: no hay nada nuevo que confirmar y no se toma dos veces. Decile que ya lo tienen.', v_nombre, v_ultimo)
                    ELSE format('No hay ningún %s armado. Armalo primero con armar_pedido y mostrale el resumen.', v_nombre) END;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM modulos.mensajes m WHERE m.phone_number_id = p_numero AND m.telefono = p_telefono AND m.creado > v.actualizado) THEN
        RETURN 'Todavía no se puede confirmar: la persona no respondió después de que se armó el resumen. Mostráselo y esperá a que diga que sí.';
    END IF;

    PERFORM pg_advisory_xact_lock(hashtextextended('pedidos:' || p_empresa, 7302));
    UPDATE modulos.pedidos SET estado = 'confirmado', confirmado = now(), actualizado = now(),
           numero = (SELECT coalesce(max(numero), 0) + 1 FROM modulos.pedidos WHERE empresa_id = p_empresa)
    WHERE id = v.id RETURNING * INTO v;
    UPDATE modulos.seguimientos SET estado = 'detenido', motivo = 'compró' WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'activo';
    INSERT INTO public.eventos (workflow_id, phone_number_id, telefono, tipo, datos)
    VALUES ('', p_numero, p_telefono, 'pedido_tomado', jsonb_strip_nulls(jsonb_build_object('pedido', v.id, 'numero', v.numero, 'total', v.total)));
    RETURN format(E'Listo: quedó tomado el %s N° %s. Avisale a la persona, con el número, y decile que el equipo la va a contactar para coordinar. '
                  || E'Después derivá la conversación: terminá tu respuesta con una línea aparte que diga ##DERIVAR## %s N° %s y, en la misma línea, lo que pidió y sus datos.',
                  v_nombre, v.numero, initcap(left(v_nombre, 1)) || substr(v_nombre, 2), v.numero);
END $$;

CREATE OR REPLACE FUNCTION modulos.cancelar_pedido(p_empresa bigint, p_numero text, p_telefono text) RETURNS text
LANGUAGE plpgsql AS $$
BEGIN
    UPDATE modulos.pedidos SET estado = 'cancelado', actualizado = now() WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'borrador';
    RETURN CASE WHEN FOUND THEN 'Se descartó lo que estaba armado y sin confirmar.'
                ELSE 'No había nada sin confirmar. Lo que ya está tomado no se cancela desde acá: si quiere cancelarlo, derivá a una persona.' END;
END $$;

-- ------------------------------------------------- seguimiento y recompra

-- Despues de cada respuesta del agente: si quedo esperando a la persona (la
-- respuesta termina en pregunta y no se derivo), empieza la secuencia de la empresa.
CREATE OR REPLACE FUNCTION modulos.programar_seguimiento(p_numero text, p_telefono text) RETURNS void
LANGUAGE plpgsql AS $$
DECLARE
    v_empresa bigint;
    v_espera boolean;
BEGIN
    SELECT empresa_id INTO v_empresa FROM modulos.numeros WHERE phone_number_id = p_numero;
    IF v_empresa IS NULL OR NOT EXISTS (SELECT 1 FROM modulos.efectivos(v_empresa) e WHERE e.modulo = 'seguimiento') THEN RETURN; END IF;
    SELECT split_part(h.message->>'content', '##DERIVAR', 1) LIKE '%?%' AND h.message->>'content' NOT LIKE '%DERIVAR%' INTO v_espera
    FROM public.n8n_chat_histories h WHERE h.session_id = p_numero || ':' || p_telefono AND h.message->>'type' = 'ai' ORDER BY h.id DESC LIMIT 1;
    IF coalesce(v_espera, false)
       AND NOT EXISTS (SELECT 1 FROM public.pausas WHERE phone_number_id = p_numero AND telefono = p_telefono AND hasta > now())
       AND NOT EXISTS (SELECT 1 FROM modulos.bajas WHERE phone_number_id = p_numero AND telefono = p_telefono) THEN
        INSERT INTO modulos.seguimientos (phone_number_id, telefono, empresa_id) VALUES (p_numero, p_telefono, v_empresa)
        ON CONFLICT (phone_number_id, telefono) DO UPDATE SET desde = now(), paso = 0, ultimo = NULL, estado = 'activo', motivo = NULL;
    ELSE
        UPDATE modulos.seguimientos SET estado = 'terminado', motivo = 'la conversación quedó cerrada o derivada'
        WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'activo';
    END IF;
END $$;

-- La persona pidio que no le escriban (lo detecta recibir() o lo avisa el agente).
CREATE OR REPLACE FUNCTION modulos.dar_de_baja(p_empresa bigint, p_numero text, p_telefono text, p_motivo text) RETURNS text
LANGUAGE plpgsql AS $$
BEGIN
    INSERT INTO modulos.bajas (phone_number_id, telefono, empresa_id, motivo) VALUES (p_numero, p_telefono, p_empresa, left(coalesce(p_motivo, ''), 200))
    ON CONFLICT DO NOTHING;
    UPDATE modulos.seguimientos SET estado = 'detenido', motivo = 'pidió la baja' WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'activo';
    RETURN 'Anotado: no se le van a mandar más mensajes de seguimiento ni avisos. Confirmáselo en una línea. Si vuelve a escribir, se la atiende igual.';
END $$;

-- Ultima compra de cada persona de la empresa: ventas e historial importado y,
-- si no usa el CRM, tambien los pedidos tomados.
CREATE OR REPLACE FUNCTION modulos.ultimas_compras(p_empresa bigint) RETURNS TABLE (phone_number_id text, telefono text, fecha date, detalle text)
LANGUAGE sql STABLE AS $$
    SELECT DISTINCT ON (c.phone_number_id, c.telefono) c.phone_number_id, c.telefono, c.fecha, c.detalle
    FROM (
        SELECT k.phone_number_id, k.telefono, k.fecha, k.detalle FROM modulos.compras k WHERE k.empresa_id = p_empresa
        UNION ALL
        SELECT p.phone_number_id, p.telefono, (p.confirmado AT TIME ZONE e.zona)::date, 'Pedido N° ' || p.numero
        FROM modulos.pedidos p JOIN modulos.empresas e ON e.id = p.empresa_id
        WHERE p.empresa_id = p_empresa AND p.estado = 'confirmado'
          AND NOT EXISTS (SELECT 1 FROM modulos.modulos_activos a WHERE a.empresa_id = p_empresa AND a.modulo = 'crm' AND a.activo)
    ) c
    ORDER BY c.phone_number_id, c.telefono, c.fecha DESC
$$;

-- Arma lo que toca mandar ahora. Lo llama tomar_envios(); se puede correr de
-- mas: cada seguimiento avanza un paso por vez y cada recompra se avisa una vez.
CREATE OR REPLACE FUNCTION modulos.generar_envios() RETURNS integer
LANGUAGE plpgsql AS $$
DECLARE
    e record;
    s record;
    p modulos.seguimiento_pasos;
    c record;
    v record;
    v_hora integer;
    v_hoy date;
    v_modo text;
    v_plantillas integer;
    v_n integer := 0;
    v_nombre text;
BEGIN
    PERFORM pg_advisory_xact_lock(7304);
    FOR e IN SELECT em.id, em.zona, em.nombre, x.modulo, x.config FROM modulos.empresas em, LATERAL modulos.efectivos(em.id) x WHERE x.modulo IN ('seguimiento', 'recompra') LOOP
        v_hora := extract(hour FROM now() AT TIME ZONE e.zona);
        v_hoy := (now() AT TIME ZONE e.zona)::date;

        IF e.modulo = 'seguimiento' THEN
            CONTINUE WHEN v_hora < coalesce((e.config->>'hora_desde')::integer, 8) OR v_hora >= coalesce((e.config->>'hora_hasta')::integer, 20);
            FOR s IN SELECT * FROM modulos.seguimientos WHERE empresa_id = e.id AND estado = 'activo' ORDER BY desde FOR UPDATE SKIP LOCKED LOOP
                SELECT * INTO p FROM modulos.seguimiento_pasos WHERE empresa_id = e.id AND activo AND orden > s.paso ORDER BY orden, id LIMIT 1;
                IF NOT FOUND THEN
                    UPDATE modulos.seguimientos SET estado = 'terminado', motivo = 'se enviaron todos los pasos' WHERE phone_number_id = s.phone_number_id AND telefono = s.telefono;
                    CONTINUE;
                END IF;
                CONTINUE WHEN now() < coalesce(s.ultimo, s.desde) + make_interval(secs => (p.horas * 3600)::double precision);
                IF EXISTS (SELECT 1 FROM modulos.bajas b WHERE b.phone_number_id = s.phone_number_id AND b.telefono = s.telefono)
                   OR EXISTS (SELECT 1 FROM public.pausas z WHERE z.phone_number_id = s.phone_number_id AND z.telefono = s.telefono AND z.hasta > now()) THEN
                    UPDATE modulos.seguimientos SET estado = 'detenido', motivo = 'pidió la baja o la atiende una persona' WHERE phone_number_id = s.phone_number_id AND telefono = s.telefono;
                    CONTINUE;
                END IF;
                -- Meta permite texto libre hasta 24 horas despues del ultimo mensaje de la persona.
                v_modo := CASE WHEN (SELECT max(m.creado) FROM modulos.mensajes m WHERE m.phone_number_id = s.phone_number_id AND m.telefono = s.telefono) > now() - interval '23 hours 50 minutes'
                               THEN 'texto' ELSE 'plantilla' END;
                IF v_modo = 'plantilla' THEN
                    IF p.plantilla = '' THEN
                        UPDATE modulos.seguimientos SET estado = 'terminado', motivo = 'pasaron 24 horas y el paso no tiene plantilla' WHERE phone_number_id = s.phone_number_id AND telefono = s.telefono;
                        CONTINUE;
                    END IF;
                    SELECT count(*) INTO v_plantillas FROM modulos.envios x
                    WHERE x.phone_number_id = s.phone_number_id AND x.canal = 'whatsapp' AND x.modo = 'plantilla' AND x.estado <> 'fallido' AND (x.creado AT TIME ZONE e.zona)::date = v_hoy;
                    CONTINUE WHEN v_plantillas >= coalesce((e.config->>'limite_diario')::integer, 250);   -- sigue mañana
                END IF;
                SELECT coalesce(nullif(k.nombre, ''), 'cliente') INTO v_nombre FROM public.contactos k WHERE k.phone_number_id = s.phone_number_id AND k.telefono = s.telefono;
                INSERT INTO modulos.envios (empresa_id, phone_number_id, telefono, tipo, canal, destino, modo, texto, plantilla, idioma, parametros, datos)
                VALUES (e.id, s.phone_number_id, s.telefono, 'seguimiento', 'whatsapp', s.telefono, v_modo, p.mensaje, p.plantilla, p.idioma,
                        jsonb_build_array(coalesce(v_nombre, 'cliente')), jsonb_build_object('paso', p.orden));
                UPDATE modulos.seguimientos SET paso = p.orden, ultimo = now() WHERE phone_number_id = s.phone_number_id AND telefono = s.telefono;
                v_n := v_n + 1;
            END LOOP;

        ELSE
            CONTINUE WHEN v_hora < 8 OR v_hora >= 20;
            -- Vencen hoy o vencieron en la ultima semana: lo mas viejo (historial recien importado) no se avisa.
            FOR c IN SELECT u.* FROM modulos.ultimas_compras(e.id) u
                     WHERE u.fecha + coalesce((e.config->>'dias')::integer, 30) BETWEEN v_hoy - 7 AND v_hoy
                       AND NOT EXISTS (SELECT 1 FROM modulos.recompras r WHERE r.phone_number_id = u.phone_number_id AND r.telefono = u.telefono AND r.compra = u.fecha) LOOP
                INSERT INTO modulos.recompras (phone_number_id, telefono, empresa_id, compra) VALUES (c.phone_number_id, c.telefono, e.id, c.fecha) ON CONFLICT DO NOTHING;
                CONTINUE WHEN NOT FOUND;
                SELECT coalesce(nullif(k.nombre, ''), 'cliente') INTO v_nombre FROM public.contactos k WHERE k.phone_number_id = c.phone_number_id AND k.telefono = c.telefono;
                v_nombre := coalesce(v_nombre, 'cliente');
                INSERT INTO public.eventos (workflow_id, phone_number_id, telefono, tipo, datos)
                VALUES ('', c.phone_number_id, c.telefono, 'recompra', jsonb_build_object('ultima_compra', c.fecha, 'detalle', nullif(c.detalle, '')));

                IF coalesce(e.config->>'avisar_vendedor', 'true') NOT IN ('false', '0') THEN
                    SELECT ve.nombre, ve.email, ve.whatsapp,
                           (SELECT nullif(trim(r.config->>'plantilla'), '') FROM modulos.efectivos(e.id) r WHERE r.modulo = 'reparto') AS plantilla,
                           (SELECT coalesce(nullif(trim(r.config->>'idioma'), ''), 'es') FROM modulos.efectivos(e.id) r WHERE r.modulo = 'reparto') AS idioma
                    INTO v FROM modulos.asignaciones a JOIN modulos.vendedores ve ON ve.id = a.vendedor_id AND ve.activo
                    WHERE a.phone_number_id = c.phone_number_id AND a.telefono = c.telefono;
                    IF NOT FOUND THEN
                        SELECT NULL::text AS nombre, nullif(n.datos->>'email_derivacion', '') AS email, NULL::text AS whatsapp, NULL::text AS plantilla, 'es' AS idioma
                        INTO v FROM modulos.numeros n WHERE n.phone_number_id = c.phone_number_id;
                    END IF;
                    IF v.email IS NOT NULL THEN
                        INSERT INTO modulos.envios (empresa_id, phone_number_id, telefono, tipo, canal, destino, asunto, texto)
                        VALUES (e.id, c.phone_number_id, c.telefono, 'recompra_vendedor', 'email', v.email, 'Recompra: ' || v_nombre || ' (' || e.nombre || ')',
                                concat('Hace ', v_hoy - c.fecha, ' días de la última compra de ', v_nombre, E'.\n\nÚltima compra: ', to_char(c.fecha, 'DD/MM/YYYY'),
                                       CASE WHEN c.detalle <> '' THEN ' · ' || c.detalle END,
                                       CASE WHEN c.telefono ~ '^\d+$' THEN E'\nWhatsApp: +' || c.telefono || E'\nAbrir chat: https://wa.me/' || c.telefono END,
                                       E'\n\nEs un buen momento para volver a ofrecerle.'));
                        v_n := v_n + 1;
                    END IF;
                    IF v.whatsapp IS NOT NULL AND v.plantilla IS NOT NULL THEN
                        INSERT INTO modulos.envios (empresa_id, phone_number_id, telefono, tipo, canal, destino, modo, plantilla, idioma, parametros)
                        VALUES (e.id, c.phone_number_id, c.telefono, 'recompra_vendedor', 'whatsapp', v.whatsapp, 'plantilla', v.plantilla, v.idioma,
                                jsonb_build_array(v_nombre || CASE WHEN c.telefono ~ '^\d+$' THEN ' (+' || c.telefono || ')' ELSE '' END,
                                                  'Recompra: su última compra fue el ' || to_char(c.fecha, 'DD/MM/YYYY') || coalesce(' · ' || nullif(c.detalle, ''), '')));
                        v_n := v_n + 1;
                    END IF;
                END IF;

                IF coalesce(trim(e.config->>'plantilla_cliente'), '') <> '' AND c.telefono ~ '^\d+$'
                   AND NOT EXISTS (SELECT 1 FROM modulos.bajas b WHERE b.phone_number_id = c.phone_number_id AND b.telefono = c.telefono)
                   AND NOT EXISTS (SELECT 1 FROM public.pausas z WHERE z.phone_number_id = c.phone_number_id AND z.telefono = c.telefono AND z.hasta > now()) THEN
                    INSERT INTO modulos.envios (empresa_id, phone_number_id, telefono, tipo, canal, destino, modo, plantilla, idioma, parametros, texto)
                    VALUES (e.id, c.phone_number_id, c.telefono, 'recompra_cliente', 'whatsapp', c.telefono, 'plantilla', trim(e.config->>'plantilla_cliente'),
                            coalesce(nullif(trim(e.config->>'idioma'), ''), 'es'), jsonb_build_array(v_nombre), '[Mensaje de recompra con la plantilla ' || trim(e.config->>'plantilla_cliente') || ']');
                    v_n := v_n + 1;
                END IF;
            END LOOP;
        END IF;
    END LOOP;
    RETURN v_n;
END $$;

-- Lo que el workflow tiene que mandar ahora. Lo que quedo tomado y sin
-- resultado (n8n se reinicio) se da por fallido: no se manda dos veces.
CREATE OR REPLACE FUNCTION modulos.tomar_envios(p_limite integer DEFAULT 50) RETURNS SETOF modulos.envios
LANGUAGE plpgsql AS $$
BEGIN
    UPDATE modulos.envios SET estado = 'fallido', error = 'quedó sin resultado' WHERE estado = 'tomado' AND creado < now() - interval '30 minutes';
    PERFORM modulos.generar_envios();
    RETURN QUERY
    UPDATE modulos.envios x SET estado = 'tomado'
    WHERE x.id IN (SELECT id FROM modulos.envios WHERE estado = 'pendiente' ORDER BY id LIMIT p_limite FOR UPDATE SKIP LOCKED)
    RETURNING x.*;
END $$;

-- Resultado de un envio. Lo que se le mando a la persona queda en la conversacion,
-- para que el agente lo sepa cuando ella responda.
CREATE OR REPLACE FUNCTION modulos.envio_resultado(p_id bigint, p_ok boolean, p_error text DEFAULT NULL) RETURNS void
LANGUAGE plpgsql AS $$
DECLARE x modulos.envios;
BEGIN
    UPDATE modulos.envios SET estado = CASE WHEN p_ok THEN 'enviado' ELSE 'fallido' END, enviado = now(), error = left(p_error, 500)
    WHERE id = p_id AND estado = 'tomado' RETURNING * INTO x;
    IF NOT FOUND THEN RETURN; END IF;
    IF p_ok AND x.canal = 'whatsapp' AND x.tipo IN ('seguimiento', 'recompra_cliente') AND x.texto <> '' THEN
        INSERT INTO public.n8n_chat_histories (session_id, message)
        VALUES (x.phone_number_id || ':' || x.telefono, jsonb_build_object('type', 'ai', 'content', x.texto, 'tool_calls', '[]'::jsonb,
                'additional_kwargs', jsonb_build_object('envio', x.tipo), 'response_metadata', '{}'::jsonb, 'invalid_tool_calls', '[]'::jsonb));
    END IF;
    INSERT INTO public.eventos (workflow_id, phone_number_id, telefono, tipo, datos)
    VALUES ('', x.phone_number_id, x.telefono, CASE x.tipo WHEN 'seguimiento' THEN 'seguimiento' ELSE 'aviso_recompra' END,
            jsonb_strip_nulls(x.datos || jsonb_build_object('ok', p_ok, 'canal', x.canal, 'modo', x.modo, 'a', CASE WHEN x.tipo = 'recompra_vendedor' THEN 'vendedor' END, 'error', left(p_error, 300))));
END $$;

-- ------------------------------------------------------------------ reparto

CREATE OR REPLACE FUNCTION modulos.en_horario(p_horario jsonb, p_zona text) RETURNS boolean
LANGUAGE sql STABLE AS $$
    SELECT p_horario IS NULL OR p_horario = '{}' OR (
        (NOT p_horario ? 'dias' OR p_horario->'dias' @> to_jsonb(extract(isodow FROM now() AT TIME ZONE p_zona)::integer))
        AND (now() AT TIME ZONE p_zona)::time BETWEEN coalesce(nullif(p_horario->>'desde', '')::time, '00:00') AND coalesce(nullif(p_horario->>'hasta', '')::time, '23:59:59'))
$$;

-- A quien va una conversacion que el agente deriva. Lee el tema que el agente
-- puso en el resumen ("[tema: clave]"), asigna un vendedor y devuelve a quien
-- avisar y que contarle:
--   {"resumen", "tema", "vendedor": {id, nombre, email, whatsapp}, "fuera_de_horario",
--    "email", "detalle", "plantilla", "idioma"}
-- Orden: regla del tema; el vendedor que ya tenia; las demas reglas; turno.
CREATE OR REPLACE FUNCTION modulos.derivar_a(p_numero text, p_telefono text, p_resumen text) RETURNS jsonb
LANGUAGE plpgsql AS $$
DECLARE
    v_empresa modulos.empresas;
    v_activos text[];
    v_cfg jsonb := '{}';
    v_clave text := lower(substring(p_resumen from '\[\s*tema\s*:\s*([A-Za-z0-9_]+)\s*\]'));
    v_resumen text := trim(regexp_replace(coalesce(p_resumen, ''), '\[\s*tema\s*:[^\]]*\]\s*', ''));
    v_tema modulos.temas;
    v_ficha jsonb;
    v modulos.vendedores;
    r modulos.reglas_reparto;
    v_motivo text;
    v_fuera boolean := false;
    v_paso integer;
    v_detalle text;
BEGIN
    SELECT e.* INTO v_empresa FROM modulos.numeros n JOIN modulos.empresas e ON e.id = n.empresa_id WHERE n.phone_number_id = p_numero;
    IF NOT FOUND THEN RETURN NULL; END IF;
    SELECT coalesce(array_agg(modulo), '{}') INTO v_activos FROM modulos.efectivos(v_empresa.id);
    SELECT coalesce(datos, '{}') INTO v_ficha FROM modulos.fichas WHERE phone_number_id = p_numero AND telefono = p_telefono;
    v_ficha := coalesce(v_ficha, '{}');
    IF 'temas' = ANY (v_activos) AND v_clave IS NOT NULL THEN
        SELECT * INTO v_tema FROM modulos.temas WHERE empresa_id = v_empresa.id AND activo AND clave = v_clave;
    END IF;

    IF 'reparto' = ANY (v_activos) THEN
        SELECT config INTO v_cfg FROM modulos.efectivos(v_empresa.id) WHERE modulo = 'reparto';
        PERFORM pg_advisory_xact_lock(hashtextextended('reparto:' || v_empresa.id, 7303));
        -- Paso 1: reglas del tema. 2: su vendedor de siempre. 3: las demas reglas. 4: turno. 5: turno, aunque este fuera de horario.
        FOR v_paso IN 1..5 LOOP
            IF v_paso = 2 THEN
                SELECT ve.* INTO v FROM modulos.asignaciones a JOIN modulos.vendedores ve ON ve.id = a.vendedor_id
                WHERE a.phone_number_id = p_numero AND a.telefono = p_telefono AND ve.activo
                  AND a.asignado > now() - make_interval(days => coalesce((v_cfg->>'conserva_dias')::integer, 180));
                IF FOUND THEN v_motivo := 'ya era su vendedor'; v_fuera := NOT modulos.en_horario(v.horario, v_empresa.zona); END IF;
            ELSIF v_paso IN (1, 3) THEN
                FOR r IN SELECT * FROM modulos.reglas_reparto x
                         WHERE x.empresa_id = v_empresa.id AND x.activo
                           AND CASE WHEN v_paso = 1 THEN x.tema <> '' AND x.tema = v_tema.clave ELSE x.tema = '' END
                           AND (x.pais = '' OR p_telefono LIKE x.pais || '%')
                           AND (x.campo = '' OR EXISTS (SELECT 1 FROM jsonb_array_elements_text(x.valores) o WHERE modulos.norm(o) = modulos.norm(v_ficha->>x.campo)))
                         ORDER BY x.orden, x.id LOOP
                    SELECT ve.* INTO v FROM modulos.vendedores ve
                    WHERE ve.empresa_id = v_empresa.id AND ve.activo AND r.vendedores @> to_jsonb(ve.id) AND modulos.en_horario(ve.horario, v_empresa.zona)
                    ORDER BY ve.ultimo_asignado NULLS FIRST, ve.id LIMIT 1;
                    IF FOUND THEN v_motivo := 'regla: ' || r.nombre; EXIT; END IF;
                END LOOP;
            ELSE
                SELECT ve.* INTO v FROM modulos.vendedores ve
                WHERE ve.empresa_id = v_empresa.id AND ve.activo AND (v_paso = 5 OR modulos.en_horario(ve.horario, v_empresa.zona))
                ORDER BY ve.ultimo_asignado NULLS FIRST, ve.id LIMIT 1;
                IF FOUND THEN v_motivo := 'turno'; v_fuera := v_paso = 5; END IF;
            END IF;
            EXIT WHEN v.id IS NOT NULL;
        END LOOP;

        IF v.id IS NOT NULL THEN
            UPDATE modulos.vendedores SET ultimo_asignado = now() WHERE id = v.id;
            INSERT INTO modulos.asignaciones AS a (phone_number_id, telefono, empresa_id, vendedor_id) VALUES (p_numero, p_telefono, v_empresa.id, v.id)
            ON CONFLICT (phone_number_id, telefono) DO UPDATE SET vendedor_id = EXCLUDED.vendedor_id, asignado = now(),
                veces = CASE WHEN a.vendedor_id = EXCLUDED.vendedor_id THEN a.veces + 1 ELSE 1 END;
            INSERT INTO public.eventos (workflow_id, phone_number_id, telefono, tipo, datos)
            VALUES ('', p_numero, p_telefono, 'asignado', jsonb_strip_nulls(jsonb_build_object(
                'vendedor', v.id, 'nombre', v.nombre, 'motivo', v_motivo, 'tema', v_tema.clave, 'fuera_de_horario', nullif(v_fuera, false))));
        END IF;
    END IF;

    -- Lo que el vendedor necesita saber: los datos de la persona y lo ultimo que se le tomo.
    SELECT concat_ws(E'\n\n',
        (SELECT E'Datos de la persona:\n' || string_agg('- ' || k.etiqueta || ': ' || (v_ficha->>k.clave), E'\n' ORDER BY k.orden, k.clave)
         FROM modulos.campos k WHERE k.empresa_id = v_empresa.id AND v_ficha ? k.clave),
        (SELECT modulos.resumen_pedido(p.id, coalesce(nullif(trim((SELECT e.config->>'nombre' FROM modulos.efectivos(v_empresa.id) e WHERE e.modulo = 'pedidos')), ''), 'pedido'))
         FROM modulos.pedidos p WHERE p.phone_number_id = p_numero AND p.telefono = p_telefono AND p.estado = 'confirmado' AND p.confirmado > now() - interval '1 hour'
         ORDER BY p.id DESC LIMIT 1))
    INTO v_detalle;

    RETURN jsonb_strip_nulls(jsonb_build_object(
        'resumen', v_resumen, 'tema', v_tema.nombre, 'detalle', nullif(v_detalle, ''),
        'vendedor', CASE WHEN v.id IS NOT NULL THEN jsonb_build_object('id', v.id, 'nombre', v.nombre, 'email', v.email, 'whatsapp', v.whatsapp) END,
        'fuera_de_horario', nullif(v_fuera, false), 'motivo', v_motivo,
        'email', coalesce(nullif(v.email, ''), nullif(v_tema.email, '')),
        'plantilla', nullif(trim(v_cfg->>'plantilla'), ''), 'idioma', coalesce(nullif(trim(v_cfg->>'idioma'), ''), 'es')));
END $$;

-- Lo que el agente tiene que saber para usar los modulos activos de la empresa:
-- "prompt" se suma a sus instrucciones y "acciones" describe la herramienta.
-- Sin acciones disponibles devuelve '{}' y atiende el agente sin herramienta.
CREATE OR REPLACE FUNCTION modulos.contexto(p_numero text, p_telefono text) RETURNS jsonb
LANGUAGE plpgsql STABLE AS $$
DECLARE
    v_empresa bigint;
    v_activos text[];
    v_prompt text := '';
    v_acciones text := '';
    v_ficha modulos.fichas;
    v_n integer;
    v_t text;
    v_faltan text;
BEGIN
    SELECT empresa_id INTO v_empresa FROM modulos.numeros WHERE phone_number_id = p_numero;
    SELECT coalesce(array_agg(modulo), '{}') INTO v_activos FROM modulos.efectivos(v_empresa);
    SELECT * INTO v_ficha FROM modulos.fichas WHERE phone_number_id = p_numero AND telefono = p_telefono;

    IF v_ficha.origen IS NOT NULL THEN
        v_prompt := v_prompt || E'\n\nDE DÓNDE LLEGÓ\nLa persona escribió desde ' || CASE v_ficha.origen->>'tipo' WHEN 'anuncio' THEN 'un anuncio' WHEN 'publicacion' THEN 'una publicación' ELSE 'un enlace' END
            || coalesce(': "' || concat_ws(' — ', v_ficha.origen->>'titulo', v_ficha.origen->>'texto') || '"', '') || '. Tenelo en cuenta para entender qué busca.';
    END IF;

    IF 'catalogo' = ANY (v_activos) THEN
        SELECT count(DISTINCT nombre), string_agg(DISTINCT nullif(categoria, ''), ', ') INTO v_n, v_t FROM modulos.productos WHERE empresa_id = v_empresa AND activo;
        v_prompt := v_prompt || E'\n\nCATÁLOGO\nEl negocio tiene ' || v_n || ' productos cargados' || coalesce(', en estas categorías: ' || v_t, '') || E'.\n'
            || E'- Para hablar de productos, variantes, precios o stock usá siempre la acción consultar_catalogo, también si ya consultaste antes: los datos cambian.\n'
            || E'- Informá solo lo que devuelve la acción, tal como figura. Nunca digas un producto, un precio, un stock, un descuento ni una variante que no esté ahí, ni los calcules por tu cuenta.\n'
            || E'- Si la acción no encuentra lo que pide, decile que no lo tenés en el catálogo y ofrecé derivar su consulta a una persona.\n'
            || E'- Si un producto "tiene foto" y la persona quiere verlo, usá la acción enviar_foto con su código. No menciones los códigos salvo que te los pidan.';
        v_acciones := v_acciones || E'\n- consultar_catalogo: busca productos del negocio. datos: {"busqueda": "palabras del producto", "categoria": "opcional"}. Con busqueda vacía muestra las categorías.'
            || E'\n- enviar_foto: manda la foto o el archivo de un producto después de tu respuesta. datos: {"codigo": "código del producto"}.';
    END IF;

    IF 'calificacion' = ANY (v_activos) THEN
        SELECT string_agg(concat('- ', k.clave, ' (', k.etiqueta, '; ',
                   CASE k.tipo WHEN 'numero' THEN 'número' WHEN 'si_no' THEN 'sí o no'
                               WHEN 'opcion' THEN 'una de: ' || (SELECT string_agg(o, ', ') FROM jsonb_array_elements_text(k.opciones) o) ELSE 'texto' END,
                   CASE WHEN k.obligatorio THEN '; obligatorio' END, ')', CASE WHEN k.ayuda <> '' THEN '. ' || k.ayuda END,
                   CASE WHEN v_ficha.datos ? k.clave THEN ' → ya lo tenés: ' || (v_ficha.datos ->> k.clave) END), E'\n' ORDER BY k.orden, k.clave),
               string_agg(k.clave, ', ' ORDER BY k.orden, k.clave) FILTER (WHERE k.obligatorio AND NOT coalesce(v_ficha.datos ? k.clave, false))
        INTO v_t, v_faltan FROM modulos.campos k WHERE k.empresa_id = v_empresa AND k.activo;
        v_prompt := v_prompt || E'\n\nDATOS DE LA PERSONA\nEl negocio quiere saber esto de cada persona:\n' || v_t || E'\n'
            || E'- Apenas la persona diga uno de estos datos, aunque no se lo hayas pedido, guardalo con la acción guardar_datos.\n'
            || E'- Pedí los que faltan de a uno, de forma natural y sin dejar de atender lo que consulta. No vuelvas a pedir uno que ya tenés.\n'
            || CASE WHEN v_faltan IS NULL THEN '- Ya están todos los obligatorios.' ELSE '- Todavía faltan los obligatorios: ' || v_faltan || '.' END;
        v_acciones := v_acciones || E'\n- guardar_datos: guarda datos de la persona. datos: {"clave": "valor", …}, con las claves de DATOS DE LA PERSONA. Podés mandar varios a la vez.';
    END IF;

    IF 'pedidos' = ANY (v_activos) THEN
        SELECT coalesce(nullif(trim(e.config->>'nombre'), ''), 'pedido'), coalesce(nullif(trim(e.config->>'datos_extra'), ''), '')
        INTO v_t, v_faltan FROM modulos.efectivos(v_empresa) e WHERE e.modulo = 'pedidos';
        v_prompt := v_prompt || E'\n\n' || upper(v_t) || E'S\n'
            || '- Cuando la persona ya decidió qué quiere, armá el ' || v_t || ' con la acción armar_pedido'
            || CASE WHEN 'catalogo' = ANY (v_activos) THEN ', con los códigos que devuelve consultar_catalogo y las cantidades.' ELSE ', con la descripción de cada cosa que pide.' END
            || CASE WHEN v_faltan <> '' THEN ' Antes pedile: ' || v_faltan || ', y mandalo en "notas".' ELSE '' END || E'\n'
            || E'- La acción te devuelve el resumen. Mostráselo completo, tal como viene, y preguntale si lo confirma.\n'
            || '- Recién cuando diga que sí, usá confirmar_pedido. Nunca digas que el ' || v_t || E' está tomado, anotado o confirmado si esa acción no te lo dijo.\n'
            || E'- Si quiere cambiar algo, volvé a armarlo completo con armar_pedido y mostrale el resumen nuevo. Si se arrepiente, usá cancelar_pedido.'
            || coalesce((SELECT E'\n- Tiene uno armado y sin confirmar:\n' || modulos.resumen_pedido(p.id, v_t) FROM modulos.pedidos p
                         WHERE p.phone_number_id = p_numero AND p.telefono = p_telefono AND p.estado = 'borrador'), '')
            || coalesce((SELECT E'\n- El último que se le tomó fue el N° ' || p.numero || ', el ' || to_char(p.confirmado AT TIME ZONE e.zona, 'DD/MM/YYYY') || '.'
                         FROM modulos.pedidos p JOIN modulos.empresas e ON e.id = p.empresa_id
                         WHERE p.phone_number_id = p_numero AND p.telefono = p_telefono AND p.estado = 'confirmado' ORDER BY p.id DESC LIMIT 1), '');
        v_acciones := v_acciones || E'\n- armar_pedido: arma el ' || v_t || ' y devuelve el resumen para mostrar. datos: {"items": [{'
            || CASE WHEN 'catalogo' = ANY (v_activos) THEN '"codigo": "código del producto"' ELSE '"descripcion": "qué pide"' END || ', "cantidad": 1}], "notas": "entrega, pago y otros datos"}.'
            || E'\n- confirmar_pedido: toma el ' || v_t || E' armado, cuando la persona ya dijo que sí al resumen. datos: {}.'
            || E'\n- cancelar_pedido: descarta el ' || v_t || E' armado y sin confirmar. datos: {}.';
    END IF;

    IF 'temas' = ANY (v_activos) THEN
        v_prompt := v_prompt || E'\n\nTEMAS DE DERIVACIÓN\nCuando derives, elegí el tema que corresponde y escribilo entre corchetes al comienzo del resumen, así: ##DERIVAR## [tema: clave] resumen. Temas:\n'
            || (SELECT string_agg('- ' || t.clave || ': ' || t.nombre || CASE WHEN t.descripcion <> '' THEN ' (' || t.descripcion || ')' ELSE '' END, E'\n' ORDER BY t.orden, t.clave)
                FROM modulos.temas t WHERE t.empresa_id = v_empresa AND t.activo)
            || E'\nSi ninguno corresponde, no pongas tema.';
    END IF;

    IF 'seguimiento' = ANY (v_activos) OR 'recompra' = ANY (v_activos) THEN
        v_prompt := v_prompt || E'\n\nSI NO QUIERE QUE LE ESCRIBAN\nSi la persona pide que no le escriban más o que la den de baja, usá la acción no_contactar y confirmale que no va a recibir más mensajes.';
        v_acciones := v_acciones || E'\n- no_contactar: la persona pidió que no le escriban más. datos: {"motivo": "lo que dijo"}.';
    END IF;

    IF v_acciones = '' THEN RETURN CASE WHEN v_prompt = '' THEN '{}'::jsonb ELSE jsonb_build_object('prompt', v_prompt) END; END IF;
    RETURN jsonb_build_object(
        'prompt', E'\n\nACCIONES\nTenés la herramienta "Acciones" para consultar y guardar datos del negocio. Usala antes de responder, las veces que haga falta. '
                  || 'La persona no ve las acciones: no las nombres.' || v_prompt,
        'acciones', 'Consulta y guarda datos del negocio. Recibe "accion" (el nombre) y "datos" (un objeto JSON). Acciones disponibles:' || v_acciones);
END $$;

-- La herramienta del agente. Siempre devuelve un texto: si algo falla, el
-- agente sigue atendiendo sin ese dato.
CREATE OR REPLACE FUNCTION modulos.accion(p_numero text, p_telefono text, p_accion text, p_datos text) RETURNS text
LANGUAGE plpgsql AS $$
DECLARE
    v_empresa bigint;
    v_modulo text;
    d jsonb;
    v_error text;
BEGIN
    SELECT empresa_id INTO v_empresa FROM modulos.numeros WHERE phone_number_id = p_numero;
    v_modulo := CASE trim(p_accion) WHEN 'consultar_catalogo' THEN 'catalogo' WHEN 'enviar_foto' THEN 'catalogo' WHEN 'guardar_datos' THEN 'calificacion'
                                    WHEN 'armar_pedido' THEN 'pedidos' WHEN 'confirmar_pedido' THEN 'pedidos' WHEN 'cancelar_pedido' THEN 'pedidos'
                                    WHEN 'no_contactar' THEN (SELECT e.modulo FROM modulos.efectivos(v_empresa) e WHERE e.modulo IN ('seguimiento', 'recompra') LIMIT 1) END;
    IF v_empresa IS NULL OR v_modulo IS NULL OR NOT EXISTS (SELECT 1 FROM modulos.efectivos(v_empresa) e WHERE e.modulo = v_modulo) THEN
        RETURN format('La acción "%s" no existe. Usá solo las de la lista.', left(p_accion, 60));
    END IF;
    BEGIN
        d := coalesce(nullif(trim(p_datos), ''), '{}')::jsonb;
        IF jsonb_typeof(d) = 'string' THEN d := (d #>> '{}')::jsonb; END IF;   -- JSON dentro de un texto
        IF jsonb_typeof(d) <> 'object' THEN RAISE EXCEPTION 'no es un objeto'; END IF;
    EXCEPTION WHEN OTHERS THEN
        RETURN '"datos" tiene que ser un objeto JSON, por ejemplo {"busqueda": "remera"}. Volvé a intentarlo.';
    END;
    BEGIN
        RETURN CASE trim(p_accion)
            WHEN 'consultar_catalogo' THEN modulos.consultar_catalogo(v_empresa, coalesce(d->>'busqueda', ''), coalesce(d->>'categoria', ''))
            WHEN 'enviar_foto' THEN modulos.enviar_foto(v_empresa, p_numero, p_telefono, coalesce(d->>'codigo', ''))
            WHEN 'guardar_datos' THEN modulos.guardar_datos(v_empresa, p_numero, p_telefono, d)
            WHEN 'armar_pedido' THEN modulos.armar_pedido(v_empresa, p_numero, p_telefono, d)
            WHEN 'confirmar_pedido' THEN modulos.confirmar_pedido(v_empresa, p_numero, p_telefono)
            WHEN 'cancelar_pedido' THEN modulos.cancelar_pedido(v_empresa, p_numero, p_telefono)
            WHEN 'no_contactar' THEN modulos.dar_de_baja(v_empresa, p_numero, p_telefono, d->>'motivo')
        END;
    EXCEPTION WHEN OTHERS THEN
        v_error := SQLERRM;
    END;
    INSERT INTO public.eventos (workflow_id, phone_number_id, telefono, tipo, datos)
    VALUES ('', p_numero, p_telefono, 'modulos_error', jsonb_build_object('accion', p_accion, 'error', left(v_error, 500)));
    RETURN 'La acción falló y no se pudo obtener ese dato. No lo inventes: decile a la persona que no lo podés confirmar ahora y ofrecé derivar su consulta.';
END $$;

-- ------------------------------------------------------------------ tablero

-- Conversaciones de la empresa en un periodo, para el tablero del portal. Una
-- conversacion es lo que una persona habla con el agente durante 24 horas: se
-- abre con un mensaje suyo y los que manda en las 24 horas siguientes son la
-- misma. La empresa es la de app.empresa_id (la fija el portal); la funcion
-- corre con permisos de su dueño porque el portal no lee la memoria por este rol.
CREATE OR REPLACE FUNCTION modulos.conversaciones(p_desde timestamptz, p_hasta timestamptz) RETURNS integer
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, public AS $$
DECLARE
    v_empresa bigint := nullif(current_setting('app.empresa_id', true), '')::bigint;
    r record;
    v_sesion text := '';
    v_abre timestamptz;
    v_n integer := 0;
BEGIN
    IF v_empresa IS NULL THEN RETURN 0; END IF;
    FOR r IN SELECT h.session_id, h.creado FROM public.n8n_chat_histories h
             WHERE h.creado >= p_desde - interval '24 hours' AND h.creado < p_hasta AND h.message->>'type' = 'human'
               AND split_part(h.session_id, ':', 1) IN (SELECT n.phone_number_id FROM modulos.numeros n WHERE n.empresa_id = v_empresa)
             ORDER BY h.session_id, h.creado LOOP
        IF r.session_id <> v_sesion OR r.creado >= v_abre + interval '24 hours' THEN
            v_sesion := r.session_id;
            v_abre := r.creado;
            IF r.creado >= p_desde THEN v_n := v_n + 1; END IF;
        END IF;
    END LOOP;
    RETURN v_n;
END $$;
CREATE INDEX IF NOT EXISTS n8n_chat_histories_creado_idx ON public.n8n_chat_histories (creado);

-- ----------------------------------------------------------------- permisos

DO $$
DECLARE t record;
BEGIN
    FOR t IN SELECT * FROM (VALUES ('empresas','id'), ('numeros','empresa_id'), ('modulos_activos','empresa_id'), ('mensajes','empresa_id'),
                                   ('productos','empresa_id'), ('campos','empresa_id'), ('fichas','empresa_id'), ('adjuntos','empresa_id'),
                                   ('pedidos','empresa_id'), ('pedido_items','empresa_id'), ('vendedores','empresa_id'), ('temas','empresa_id'),
                                   ('reglas_reparto','empresa_id'), ('asignaciones','empresa_id'),
                                   ('seguimiento_pasos','empresa_id'), ('seguimientos','empresa_id'), ('bajas','empresa_id'), ('compras','empresa_id'),
                                   ('recompras','empresa_id'), ('envios','empresa_id')) v(tabla, col) LOOP
        EXECUTE format('ALTER TABLE modulos.%I ENABLE ROW LEVEL SECURITY', t.tabla);
        EXECUTE format('DROP POLICY IF EXISTS por_empresa ON modulos.%I', t.tabla);
        EXECUTE format('CREATE POLICY por_empresa ON modulos.%I USING (%I = nullif(current_setting(''app.empresa_id'', true), '''')::bigint)', t.tabla, t.col);
    END LOOP;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'portal_modulos') THEN
        GRANT USAGE ON SCHEMA modulos TO portal_modulos;
        GRANT SELECT ON modulos.catalogo_modulos, modulos.mensajes, modulos.fichas, modulos.pedidos, modulos.pedido_items,
              modulos.seguimientos, modulos.recompras, modulos.envios TO portal_modulos;
        GRANT SELECT, INSERT, UPDATE, DELETE ON modulos.seguimiento_pasos, modulos.compras, modulos.bajas TO portal_modulos;
        GRANT USAGE ON SEQUENCE modulos.seguimiento_pasos_id_seq, modulos.compras_id_seq TO portal_modulos;
        GRANT SELECT, INSERT, UPDATE, DELETE ON modulos.empresas, modulos.numeros, modulos.modulos_activos, modulos.productos, modulos.campos,
              modulos.vendedores, modulos.temas, modulos.reglas_reparto, modulos.asignaciones TO portal_modulos;
        GRANT USAGE ON SEQUENCE modulos.productos_id_seq, modulos.vendedores_id_seq, modulos.reglas_reparto_id_seq TO portal_modulos;
    END IF;
END $$;
REVOKE EXECUTE ON ALL FUNCTIONS IN SCHEMA modulos FROM PUBLIC;
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'portal_modulos') THEN
        GRANT EXECUTE ON FUNCTION modulos.efectivos(bigint), modulos.avisos(bigint), modulos.dato_cumplido(bigint, text), modulos.ultimas_compras(bigint),
              modulos.conversaciones(timestamptz, timestamptz) TO portal_modulos;
    END IF;
END $$;

-- Consumo de IA con mas de un modelo o servicio: el detalle por modelo. El total
-- de la ejecucion sigue en las columnas de siempre, que son las que lee el portal.
ALTER TABLE public.consumos ADD COLUMN IF NOT EXISTS detalle jsonb;
