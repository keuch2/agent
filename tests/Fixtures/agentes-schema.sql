-- Copia del esquema de la base "agentes" de n8n (var/www/n8n/deploy/agentes-schema.sql)
-- para los tests. Mantener sincronizada.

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

CREATE TABLE IF NOT EXISTS n8n_chat_histories (
    id         SERIAL PRIMARY KEY,
    session_id VARCHAR(255) NOT NULL,  -- phone_number_id:telefono
    message    JSONB NOT NULL          -- {type: human|ai, content: texto, ...}
);
ALTER TABLE n8n_chat_histories ADD COLUMN IF NOT EXISTS creado timestamptz DEFAULT now();
CREATE INDEX IF NOT EXISTS n8n_chat_histories_session_idx ON n8n_chat_histories (session_id, id);

CREATE TABLE IF NOT EXISTS contactos (
    phone_number_id text        NOT NULL,  -- numero del agente
    telefono        text        NOT NULL,  -- WhatsApp del cliente final
    nombre          text,                  -- nombre de perfil en WhatsApp
    primer_mensaje  timestamptz NOT NULL DEFAULT now(),
    ultimo_mensaje  timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (phone_number_id, telefono)
);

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

CREATE TABLE IF NOT EXISTS consumo_control (
    id    integer     PRIMARY KEY DEFAULT 1 CHECK (id = 1),
    hasta timestamptz NOT NULL DEFAULT '-infinity'
);
INSERT INTO consumo_control (id) VALUES (1) ON CONFLICT DO NOTHING;

CREATE TABLE IF NOT EXISTS cupos_credito (
    phone_number_id text        PRIMARY KEY,
    cupo            text        NOT NULL,
    creditos_mes    integer     NOT NULL CHECK (creditos_mes >= 0),
    zona            text        NOT NULL DEFAULT 'America/Asuncion',
    actualizado     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS cupos_credito_cupo_idx ON cupos_credito (cupo);
