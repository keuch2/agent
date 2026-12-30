-- Base "agentes": estado compartido por los agentes de WhatsApp de todos los
-- clientes (separada de la base interna de n8n).
--   * n8n_chat_histories: memoria de cada conversacion. La crea sola el nodo
--     "Postgres Chat Memory" (sesion = phone_number_id:telefono).
--   * pausas: contactos derivados a una persona; mientras "hasta" no vence,
--     el agente no responde a ese contacto.
--
-- Crear la base (una sola vez, como superusuario de Postgres):
--   CREATE USER agentes WITH PASSWORD 'CLAVE';
--   CREATE DATABASE agentes OWNER agentes ENCODING 'UTF8';
-- Despues, como usuario agentes:
--   psql -h 127.0.0.1 -U agentes -d agentes -f deploy/agentes-schema.sql
--
-- Reactivar el agente para un contacto antes de que venza la pausa:
--   DELETE FROM pausas WHERE telefono = '5959XXXXXXXX';
-- Ver pausas vigentes:
--   SELECT * FROM pausas WHERE hasta > now() ORDER BY hasta;

CREATE TABLE IF NOT EXISTS pausas (
    phone_number_id text        NOT NULL,  -- numero del agente (Meta Phone Number ID)
    telefono        text        NOT NULL,  -- WhatsApp del cliente final
    hasta           timestamptz NOT NULL,  -- el agente vuelve a responder despues de esta hora
    motivo          text        NOT NULL DEFAULT 'derivacion',
    aviso_enviado   boolean     NOT NULL DEFAULT false,  -- ya se le dijo que lo atiende una persona
    creado          timestamptz NOT NULL DEFAULT now(),
    actualizado     timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (phone_number_id, telefono)
);

CREATE INDEX IF NOT EXISTS pausas_hasta_idx ON pausas (hasta);

-- Memoria de conversaciones. La crea el nodo Postgres Chat Memory con estas
-- mismas columnas si no existe; se crea aca para poder agregarle "creado"
-- (hora de cada mensaje), que usa el portal de clientes.
CREATE TABLE IF NOT EXISTS n8n_chat_histories (
    id         SERIAL PRIMARY KEY,
    session_id VARCHAR(255) NOT NULL,  -- phone_number_id:telefono
    message    JSONB NOT NULL          -- {type: human|ai, content: texto, ...}
);
ALTER TABLE n8n_chat_histories ADD COLUMN IF NOT EXISTS creado timestamptz DEFAULT now();
CREATE INDEX IF NOT EXISTS n8n_chat_histories_session_idx ON n8n_chat_histories (session_id, id);
-- Mensajes de un numero en un periodo: el portal los busca asi (estadisticas,
-- leads con mensajes nuevos, conversaciones del mes) y sin esto recorre toda la tabla.
CREATE INDEX IF NOT EXISTS n8n_chat_histories_numero_creado_idx ON n8n_chat_histories (split_part(session_id, ':', 1), creado);

-- Contactos: nombre de perfil de WhatsApp de cada cliente final, para el
-- portal de clientes (agent.codexpy.com). Lo actualiza el nodo "Registrar
-- contacto" con cada mensaje recibido.
CREATE TABLE IF NOT EXISTS contactos (
    phone_number_id text        NOT NULL,  -- numero del agente
    telefono        text        NOT NULL,  -- WhatsApp del cliente final
    nombre          text,                  -- nombre de perfil en WhatsApp
    primer_mensaje  timestamptz NOT NULL DEFAULT now(),
    ultimo_mensaje  timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (phone_number_id, telefono)
);

-- Eventos de los agentes, para las acciones y estadisticas del portal.
-- Las derivaciones NO se registran aca: salen de la marca ##DERIVAR## que la
-- memoria guarda en la respuesta del agente (asi cubren todo el historial).
--   respuesta        el agente respondio; datos.demora_ms = demora desde el mensaje
--   aviso_email      aviso de derivacion por email; datos.ok, datos.error
--   aviso_whatsapp   aviso de derivacion por WhatsApp; datos.ok, datos.error
--   mensaje_en_pausa el cliente escribio con el agente en pausa
--   no_texto         llego un mensaje que no es texto; datos.tipo
--   sin_creditos     se agoto el cupo del mes; el agente derivo sin llamar a Claude;
--                    datos.consumidos, datos.creditos_mes
--   seguimiento      el agente pregunto, el cliente no respondio en minutos_seguimiento
--                    y se le mando mensaje_seguimiento; datos.minutos
--   comentario_ignorado comentario de Facebook o Instagram que no es una consulta;
--                    datos.canal, datos.comentario
CREATE TABLE IF NOT EXISTS eventos (
    id              bigserial   PRIMARY KEY,
    workflow_id     text        NOT NULL,  -- ID del workflow del agente en n8n
    phone_number_id text        NOT NULL,
    telefono        text        NOT NULL,
    tipo            text        NOT NULL,
    datos           jsonb       NOT NULL DEFAULT '{}',
    creado          timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS eventos_numero_creado_idx ON eventos (phone_number_id, creado);
CREATE INDEX IF NOT EXISTS eventos_contacto_idx ON eventos (phone_number_id, telefono);

-- Consumo de IA: una fila por ejecucion de un agente que llamo a Claude. La
-- escribe el workflow "Consumo de IA" (workflows/consumo-ia.json) leyendo las
-- ejecuciones guardadas de n8n, con unos minutos de demora.
-- 1 credito = US$0,01 de costo real de la API (CREDITO_USD en ese workflow).
CREATE TABLE IF NOT EXISTS consumos (
    execution_id    bigint        PRIMARY KEY,  -- ID de la ejecucion en n8n
    workflow_id     text          NOT NULL,
    phone_number_id text          NOT NULL,
    telefono        text          NOT NULL,
    modelo          text          NOT NULL,
    tokens_entrada  integer       NOT NULL,
    tokens_salida   integer       NOT NULL,
    costo_usd       numeric(12,6) NOT NULL,
    creditos        numeric(12,4) NOT NULL,     -- costo_usd / CREDITO_USD
    creado          timestamptz   NOT NULL      -- inicio de la ejecucion
);
CREATE INDEX IF NOT EXISTS consumos_numero_creado_idx ON consumos (phone_number_id, creado);

-- Hasta donde leyo el workflow "Consumo de IA" (stoppedAt de la ultima ejecucion vista).
CREATE TABLE IF NOT EXISTS consumo_control (
    id    integer     PRIMARY KEY DEFAULT 1 CHECK (id = 1),
    hasta timestamptz NOT NULL DEFAULT '-infinity'
);
INSERT INTO consumo_control (id) VALUES (1) ON CONFLICT DO NOTHING;

-- Cupo mensual de creditos por empresa. Lo escribe el PORTAL (es la unica
-- tabla que el portal modifica; ademas inserta en n8n_chat_histories los
-- mensajes de las difusiones): una fila por numero de la empresa,
-- todas con el mismo "cupo" (ID de la empresa en el portal). Sin filas para un
-- numero = sin limite. El mes se cuenta en la zona horaria de la empresa.
-- El agente consulta el saldo antes de llamar a Claude (nodo "Consultar
-- creditos"); sin saldo, deriva a una persona.
CREATE TABLE IF NOT EXISTS cupos_credito (
    phone_number_id text        PRIMARY KEY,
    cupo            text        NOT NULL,
    creditos_mes    integer     NOT NULL CHECK (creditos_mes >= 0),
    zona            text        NOT NULL DEFAULT 'America/Asuncion',
    actualizado     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS cupos_credito_cupo_idx ON cupos_credito (cupo);

-- Estados de los mensajes enviados (sent, delivered, read, failed), tal como
-- los avisa Meta por webhook. Los escribe "Entrada WhatsApp" (nodo "Registrar
-- estados") para todos los numeros. El portal los lee por wamid para saber que
-- paso con cada mensaje de una difusion. "error" es el primer error que manda
-- Meta en un estado failed ({code, title, message, error_data}).
CREATE TABLE IF NOT EXISTS estados_mensaje (
    wamid           text        NOT NULL,  -- ID del mensaje en Meta
    estado          text        NOT NULL,  -- sent, delivered, read, failed
    phone_number_id text        NOT NULL,
    telefono        text        NOT NULL,
    momento         timestamptz NOT NULL,  -- hora del estado segun Meta
    error           jsonb,
    creado          timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (wamid, estado)
);
CREATE INDEX IF NOT EXISTS estados_mensaje_creado_idx ON estados_mensaje (creado);

-- ---------------------------------------------------------------------------
-- Community Manager IA (bin/generar-community.py): un solo agente de Facebook
-- e Instagram para todas las organizaciones que atiende Mister Co.
-- Una fila por organizacion; se carga con bin/organizacion.py desde
-- clientes/community/*.md. pagina_id hace de phone_number_id en el resto de
-- las tablas (memoria, pausas, contactos, eventos, consumos, cupos).
CREATE TABLE IF NOT EXISTS organizaciones (
    pagina_id    text        PRIMARY KEY,           -- pagina de Facebook
    instagram_id text        UNIQUE,                -- cuenta profesional de Instagram (1784...)
    nombre       text        NOT NULL,
    info         text        NOT NULL,              -- todo lo que el agente sabe de la organizacion
    tono         text        NOT NULL DEFAULT '',
    equipo       text        NOT NULL,              -- emails que reciben los casos y pueden dar instrucciones (con comas)
    activa       boolean     NOT NULL DEFAULT false, -- false = el agente no contesta
    actualizado  timestamptz NOT NULL DEFAULT now()
);

-- Casos que el agente consulta al equipo por email. El codigo va en el asunto
-- y es la llave para responder: no mostrarlo fuera del equipo.
--   abierto            espera al equipo
--   procesando         se esta ejecutando la respuesta del equipo
--   esperando_cliente  el equipo pidio preguntarle algo a la persona
--   cerrado
CREATE TABLE IF NOT EXISTS casos (
    codigo         text        PRIMARY KEY DEFAULT 'CM-' || upper(substr(replace(gen_random_uuid()::text, '-', ''), 1, 12)),
    pagina_id      text        NOT NULL REFERENCES organizaciones (pagina_id),
    telefono       text        NOT NULL,            -- fb-<PSID> o ig-<IGSID>
    canal          text        NOT NULL,            -- facebook, instagram
    evento         text        NOT NULL,            -- mensaje, comentario
    usuario_id     text        NOT NULL,
    usuario        text,
    nombre         text,
    comment_id     text,
    publicacion    text,
    enlace         text,
    texto          text        NOT NULL,
    tipo           text        NOT NULL,            -- queja, salud, politica, experto, sin_dato, venta, persona, equipo, sin_creditos
    resumen        text,
    sugerencia     text,
    estado         text        NOT NULL DEFAULT 'abierto',
    privado_usado  boolean     NOT NULL DEFAULT false, -- Meta: un solo privado por comentario
    ultimo_privado timestamptz,                     -- ultimo privado de la persona (ventana de 24 h)
    recordatorios  integer     NOT NULL DEFAULT 0,
    respuesta      text,                            -- lo que indico el equipo
    respondio      text,
    creado         timestamptz NOT NULL DEFAULT now(),
    actualizado    timestamptz NOT NULL DEFAULT now(), -- ultima novedad de la persona
    tomado         timestamptz,
    cerrado        timestamptz
);
CREATE UNIQUE INDEX IF NOT EXISTS casos_abiertos_idx ON casos (pagina_id, telefono, (COALESCE(comment_id, '')))
    WHERE estado <> 'cerrado';
CREATE INDEX IF NOT EXISTS casos_contacto_idx ON casos (pagina_id, telefono);

-- IDs de Meta ya vistos: "entrada" evita responder dos veces si Meta repite un
-- aviso; "salida" distingue lo que envio el agente de lo que escribio una
-- persona del equipo desde la bandeja (que pausa al agente).
CREATE TABLE IF NOT EXISTS cm_mensajes (
    id        text        PRIMARY KEY,
    direccion text        NOT NULL,
    creado    timestamptz NOT NULL DEFAULT now()
);

-- Rol de solo lectura del portal de clientes (crear una vez, como superusuario):
--   CREATE ROLE portal_lector LOGIN PASSWORD 'CLAVE';
--   GRANT CONNECT ON DATABASE agentes TO portal_lector;
--   GRANT USAGE ON SCHEMA public TO portal_lector;
--   GRANT SELECT ON ALL TABLES IN SCHEMA public TO portal_lector;
--   ALTER DEFAULT PRIVILEGES FOR ROLE agentes IN SCHEMA public GRANT SELECT ON TABLES TO portal_lector;
--   GRANT INSERT, UPDATE, DELETE ON cupos_credito TO portal_lector;
--   -- Difusiones: el portal guarda en la memoria del agente el mensaje que envio,
--   -- para que el agente tenga el contexto cuando el contacto responde.
--   GRANT INSERT ON n8n_chat_histories TO portal_lector;
--   GRANT USAGE ON SEQUENCE n8n_chat_histories_id_seq TO portal_lector;
