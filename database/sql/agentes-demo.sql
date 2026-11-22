-- Datos de demostracion para la base "agentes" LOCAL (nunca en produccion).
-- Numero de agente ficticio DEMO0001; registrarlo en /admin/agents para verlo.
--   psql -h 127.0.0.1 -U agentes -d agentes -f database/sql/agentes-demo.sql
-- Borrarlos:
--   DELETE FROM n8n_chat_histories WHERE session_id LIKE 'DEMO0001:%';
--   DELETE FROM eventos WHERE phone_number_id = 'DEMO0001';
--   DELETE FROM contactos WHERE phone_number_id = 'DEMO0001';
--   DELETE FROM pausas WHERE phone_number_id = 'DEMO0001';

DELETE FROM n8n_chat_histories WHERE session_id LIKE 'DEMO0001:%';
DELETE FROM eventos WHERE phone_number_id = 'DEMO0001';
DELETE FROM contactos WHERE phone_number_id = 'DEMO0001';
DELETE FROM pausas WHERE phone_number_id = 'DEMO0001';

-- 60 conversaciones repartidas en los ultimos 30 dias, a distintas horas.
WITH c AS (
    SELECT g AS n,
           '5959' || lpad((81000000 + g * 7919)::text, 8, '0') AS telefono,
           date_trunc('hour', now()) - (g % 30) * interval '1 day'
             - ((g * 5) % 24) * interval '1 hour' + (g % 50) * interval '1 minute' AS inicio
      FROM generate_series(1, 60) g
)
INSERT INTO n8n_chat_histories (session_id, message, creado)
SELECT 'DEMO0001:' || telefono, m.message, inicio + m.desfase
  FROM c,
  LATERAL (VALUES
    (jsonb_build_object('type', 'human', 'content',
        (ARRAY['Hola, ¿qué servicios ofrecen?', 'Buenas, quería consultar precios de una página web',
               'Necesito un agente de IA para mi empresa', '¿Hacen campañas en Instagram?',
               'Hola! ¿Dónde están ubicados?'])[1 + n % 5]), interval '0'),
    (jsonb_build_object('type', 'ai', 'content',
        (ARRAY['¡Hola! Hacemos comunicación, tecnología y desarrollo digital. ¿Qué necesitás?',
               '¡Hola! Cada propuesta se arma según el proyecto. ¿Me contás un poco más?',
               '¡Genial! ¿En qué canal lo usarías: WhatsApp, web o redes?',
               'Sí, gestionamos campañas en Meta Ads. ¿Para qué marca sería?',
               'Estamos en San Rafael 1165 casi Corrientes, Asunción.'])[1 + n % 5]), interval '6 seconds'),
    (jsonb_build_object('type', 'human', 'content',
        (ARRAY['Para una tienda de ropa', 'Es para Comercial Demo S.A.', 'Por WhatsApp, para ventas',
               'Gracias', 'Perfecto, gracias'])[1 + n % 5]), interval '3 minutes'),
    (jsonb_build_object('type', 'ai', 'content',
        CASE WHEN n % 3 = 0
             THEN E'Perfecto, le paso tus datos al equipo y te contactan a la brevedad.\n##DERIVAR## Cliente demo ' || n || ' pide presupuesto; ' ||
                  (ARRAY['tienda online', 'sitio web corporativo', 'agente de IA por WhatsApp', 'campaña en Meta', 'consulta general'])[1 + n % 5]
             ELSE '¡Gracias por escribirnos! Cualquier otra consulta, acá estoy.' END), interval '3 minutes 5 seconds')
  ) AS m(message, desfase);

INSERT INTO contactos (phone_number_id, telefono, nombre, primer_mensaje, ultimo_mensaje)
SELECT DISTINCT ON (split_part(session_id, ':', 2)) 'DEMO0001', split_part(session_id, ':', 2),
       (ARRAY['Ana Benítez', 'Luis Gómez', 'María Fernández', 'Carlos Duarte', 'Sofía Ramírez', NULL])[1 + (id % 6)],
       creado, creado
  FROM n8n_chat_histories WHERE session_id LIKE 'DEMO0001:%' ORDER BY split_part(session_id, ':', 2), id;

INSERT INTO eventos (workflow_id, phone_number_id, telefono, tipo, datos, creado)
SELECT 'AgenteDemo01', 'DEMO0001', split_part(session_id, ':', 2), 'respuesta',
       jsonb_build_object('demora_ms', 2500 + (id * 37) % 6000), creado
  FROM n8n_chat_histories WHERE session_id LIKE 'DEMO0001:%' AND message->>'type' = 'ai';

INSERT INTO eventos (workflow_id, phone_number_id, telefono, tipo, datos, creado)
SELECT 'AgenteDemo01', 'DEMO0001', split_part(session_id, ':', 2), t.tipo,
       CASE WHEN t.tipo = 'aviso_whatsapp' AND id % 4 = 0
            THEN '{"ok": false, "error": "Plantilla aviso_derivacion no aprobada"}'::jsonb
            ELSE '{"ok": true}'::jsonb END,
       creado + interval '2 seconds'
  FROM n8n_chat_histories, (VALUES ('aviso_email'), ('aviso_whatsapp')) AS t(tipo)
 WHERE session_id LIKE 'DEMO0001:%' AND message->>'content' LIKE '%##DERIVAR##%';

INSERT INTO pausas (phone_number_id, telefono, hasta, motivo)
SELECT 'DEMO0001', split_part(session_id, ':', 2), creado + interval '24 hours', 'derivacion'
  FROM n8n_chat_histories
 WHERE session_id LIKE 'DEMO0001:%' AND message->>'content' LIKE '%##DERIVAR##%' AND creado > now() - interval '24 hours'
ON CONFLICT DO NOTHING;
