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
-- configurar, para que el portal arme el formulario ("tipo": entero o texto).
CREATE TABLE IF NOT EXISTS modulos.catalogo_modulos (
    clave       text    PRIMARY KEY,
    nombre      text    NOT NULL,
    descripcion text    NOT NULL,
    orden       integer NOT NULL,
    requiere    jsonb   NOT NULL DEFAULT '[]',
    campos      jsonb   NOT NULL DEFAULT '[]',
    disponible  boolean NOT NULL DEFAULT false       -- false = todavia no esta hecho: no se puede activar
);

INSERT INTO modulos.catalogo_modulos (clave, nombre, descripcion, orden, requiere, campos, disponible) VALUES
('mensajes_seguidos', 'Mensajes seguidos', 'Junta los mensajes que una persona manda uno atrás del otro y responde una sola vez.', 10, '[]',
 '[{"clave":"segundos_espera","etiqueta":"Segundos de espera después del último mensaje","tipo":"entero","defecto":8,"min":1,"max":30},
   {"clave":"segundos_maximo","etiqueta":"Espera máxima si la persona sigue escribiendo","tipo":"entero","defecto":30,"min":5,"max":60}]', true),
('audios', 'Audios', 'Transcribe los audios que manda la persona y los atiende como texto. Si un audio no se puede escuchar, le pide que escriba.', 20, '[]',
 '[{"clave":"minutos_maximo","etiqueta":"Duración máxima de un audio, en minutos","tipo":"entero","defecto":5,"min":1,"max":30},
   {"clave":"mensaje_no_entendido","etiqueta":"Mensaje cuando no se puede escuchar el audio","tipo":"texto","defecto":"No pude escuchar tu audio. ¿Me lo escribís, por favor?","max":300}]', true)
ON CONFLICT (clave) DO UPDATE SET nombre = EXCLUDED.nombre, descripcion = EXCLUDED.descripcion, orden = EXCLUDED.orden,
    requiere = EXCLUDED.requiere, campos = EXCLUDED.campos, disponible = EXCLUDED.disponible;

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
LANGUAGE sql STABLE AS $$ SELECT false $$;  -- cada parte agrega los suyos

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
             LATERAL (SELECT coalesce(jsonb_object_agg(e.modulo, e.config), '{}') AS modulos FROM modulos.efectivos(n.empresa_id) e) m
        WHERE n.phone_number_id = p_numero
    ), '{"usa_motor": false}')
$$;

-- Anota un mensaje. false = ya estaba (Meta repitio el aviso): no hacer nada.
DROP FUNCTION IF EXISTS modulos.recibir(text, text, text, text, text);
CREATE OR REPLACE FUNCTION modulos.recibir(p_numero text, p_telefono text, p_wamid text, p_tipo text, p_texto text, p_medio text DEFAULT NULL) RETURNS boolean
LANGUAGE sql AS $$
    WITH nuevo AS (
        INSERT INTO modulos.mensajes (phone_number_id, wamid, empresa_id, telefono, tipo, texto, medio)
        SELECT n.phone_number_id, p_wamid, n.empresa_id, p_telefono, p_tipo, coalesce(p_texto, ''), nullif(p_medio, '')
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
        WHERE phone_number_id = p_numero AND telefono = p_telefono AND estado = 'pendiente' RETURNING id, tipo, texto, medio)
    SELECT string_agg(texto, E'\n' ORDER BY id) FILTER (WHERE tipo = 'text'),
           CASE WHEN bool_or(tipo = 'text') THEN 'text' ELSE (array_agg(tipo ORDER BY id DESC))[1] END,
           coalesce(jsonb_agg(tipo ORDER BY id) FILTER (WHERE tipo <> 'text'), '[]'),
           jsonb_agg(jsonb_build_object('id', id, 'tipo', tipo, 'texto', texto, 'medio', medio) ORDER BY id)
    INTO v_texto, v_tipo, v_otros, v_partes FROM tomados;
    RETURN jsonb_build_object('estado', 'mio', 'turno', v_turno, 'texto', coalesce(v_texto, ''), 'tipo', v_tipo, 'otros', v_otros, 'partes', v_partes);
END $$;

CREATE OR REPLACE FUNCTION modulos.marcar_salida(p_turno uuid) RETURNS void
LANGUAGE sql AS $$ UPDATE modulos.turnos SET con_salida = true WHERE turno = p_turno $$;

CREATE OR REPLACE FUNCTION modulos.cerrar_turno(p_turno uuid, p_estado text DEFAULT 'atendido') RETURNS void
LANGUAGE sql AS $$
    UPDATE modulos.mensajes SET estado = p_estado WHERE turno = p_turno;
    DELETE FROM modulos.turnos WHERE turno = p_turno;
$$;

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

-- ----------------------------------------------------------------- permisos

DO $$
DECLARE t record;
BEGIN
    FOR t IN SELECT * FROM (VALUES ('empresas','id'), ('numeros','empresa_id'), ('modulos_activos','empresa_id'), ('mensajes','empresa_id')) v(tabla, col) LOOP
        EXECUTE format('ALTER TABLE modulos.%I ENABLE ROW LEVEL SECURITY', t.tabla);
        EXECUTE format('DROP POLICY IF EXISTS por_empresa ON modulos.%I', t.tabla);
        EXECUTE format('CREATE POLICY por_empresa ON modulos.%I USING (%I = nullif(current_setting(''app.empresa_id'', true), '''')::bigint)', t.tabla, t.col);
    END LOOP;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'portal_modulos') THEN
        GRANT USAGE ON SCHEMA modulos TO portal_modulos;
        GRANT SELECT ON modulos.catalogo_modulos, modulos.mensajes TO portal_modulos;
        GRANT SELECT, INSERT, UPDATE, DELETE ON modulos.empresas, modulos.numeros, modulos.modulos_activos TO portal_modulos;
    END IF;
END $$;
REVOKE EXECUTE ON ALL FUNCTIONS IN SCHEMA modulos FROM PUBLIC;
DO $$ BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'portal_modulos') THEN
        GRANT EXECUTE ON FUNCTION modulos.efectivos(bigint), modulos.avisos(bigint), modulos.dato_cumplido(bigint, text) TO portal_modulos;
    END IF;
END $$;

-- Consumo de IA con mas de un modelo o servicio: el detalle por modelo. El total
-- de la ejecucion sigue en las columnas de siempre, que son las que lee el portal.
ALTER TABLE public.consumos ADD COLUMN IF NOT EXISTS detalle jsonb;
