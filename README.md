# Portal de agentes

Portal web donde los clientes de Mister Co. ven lo que hacen sus agentes de WhatsApp: estadísticas, leads (ficha de cada contacto con su embudo de ventas y el historial de conversaciones) y acciones (derivaciones a una persona y avisos al equipo). El superadministrador crea las empresas y sus usuarios, registra los agentes y decide qué ve cada usuario.

Los agentes **no** corren acá: se construyen y operan en n8n (https://agentic.codexpy.com, proyecto `var/www/agentic`). Este portal solo **lee** la base `agentes` de n8n con un rol de solo lectura.

Laravel 13 · PHP 8.4 · React + TypeScript (Inertia) · PostgreSQL 16 · Redis.

## Cómo encaja con n8n

```
WhatsApp ──► n8n (un workflow por agente) ──escribe──► base "agentes"
                                                     n8n_chat_histories, pausas, contactos, eventos, consumos
                                                             ▲ solo lectura (rol portal_lector)
Portal (este proyecto) ──lee─────────────────────────────────┘
   └─escribe solo cupos_credito (cupo mensual de créditos de cada empresa)
   └─ base propia agente_atc: empresas, usuarios, agentes, accesos, auditoría
```

- Un **agente** se registra en `/admin/agents` con el ID de su workflow en n8n y uno o más **Phone Number ID** de Meta. Sus datos se buscan en la base de n8n por esos números (`session_id` = `phone_number_id:telefono`). Al cambiar del número de prueba al definitivo se agrega el nuevo y se deja el viejo, así no se pierde historial.
- **Derivaciones**: salen de la marca `##DERIVAR## <resumen>` que el agente escribe al final de su respuesta y la memoria de n8n guarda. Si se cambia esa marca en la plantilla de n8n, hay que cambiar `AgentData::HANDOVER_MARKER`.
- **Eventos** (demora de respuesta, avisos por email y WhatsApp con su resultado, mensajes durante la pausa, mensajes que no son texto) y **contactos** (nombre de perfil) los registran los nodos `Registrar …` de la plantilla de n8n (`bin/parche-eventos.py` en el proyecto n8n).
- **Créditos de IA**: cada empresa puede tener un cupo mensual ("Créditos de IA por mes" en `/admin/tenants`; vacío = sin límite; 1 crédito = US$0,01 de costo real de Claude; se renueva el día 1 en la zona horaria de la empresa). El portal lo copia a `cupos_credito` (una fila por Phone Number ID) con `SyncCreditQuota` al guardar la empresa o los números de un agente; es la **única tabla de n8n donde escribe**. El consumo lo calcula n8n en `consumos` (workflow "Consumo de IA"); el dashboard muestra consumidos / disponibles del mes, y al agotarse el agente deriva todo a una persona. Para reescribir todos los cupos: `php artisan agents:sync-credit-quotas`.
- El esquema de la base `agentes` vive en `var/www/agentic/deploy/agentes-schema.sql`; `tests/Fixtures/agentes-schema.sql` es una copia para los tests: mantenerlas iguales.

## Desarrollo local (Homebrew)

```sh
brew install postgresql@16 redis
brew services start postgresql@16 && brew services start redis
```

Base de datos y roles (local: contraseña = nombre del rol):

```sh
PSQL=/opt/homebrew/opt/postgresql@16/bin/psql
for db in agente_atc agente_atc_test; do
  $PSQL -d postgres -v db=$db -v owner_pw="'agente_owner'" -v admin_pw="'agente_admin'" -v app_pw="'agente_app'" -f database/sql/bootstrap.sql
done
```

Aplicación:

```sh
composer install && npm install
cp .env.example .env && php artisan key:generate   # completar DB_*_PASSWORD y AGENTES_DB_*
php artisan migrate --database=pgsql_owner
php artisan db:seed --database=pgsql_admin           # roles y datos demo
npm run build
```

Base de n8n en local: la crea el proyecto n8n (`deploy/agentes-schema.sql`). El portal necesita el rol de solo lectura `portal_lector` (instrucciones al final de ese archivo) y sus datos en `AGENTES_DB_*`. Para ver el portal con datos, `database/sql/agentes-demo.sql` carga conversaciones de un número ficticio `DEMO0001` (solo local); registralo en `/admin/agents`.

Se sirve desde la raíz de su propio host (Inertia y Wayfinder generan URLs absolutas): VirtualHost `agente-atc.localhost` en `/opt/homebrew/etc/httpd/extra/httpd-agente-atc.conf`. Si el login no responde y el `error_log` de Apache muestra `objc ... fork() ... Crashing instead`, es el mod_php de macOS: usar `php artisan serve --port=8123` para probar.

Usuarios demo (contraseña `password`): `superadmin@misterco.test`, `admin@demo.test`, `lector@demo.test`, `admin@otra.test`.

## Diseño

El portal usa el sistema de diseño de Mister Co., el mismo que Mister Reports: banda navy arriba, riel navy a la izquierda, títulos en Montserrat, texto en Hanken Grotesk y botones píldora con el azul eléctrico como acción principal. La fuente de verdad de colores y componentes es `public/css/app.css` del proyecto Mister Reports; acá están volcados en `resources/css/app.css`. Solo hay modo claro.

## Multiempresa y accesos

- Una sola base; toda tabla de negocio tiene `tenant_id` y usa el trait `BelongsToTenant`.
- `TenantContext` guarda la empresa activa del request o job. Sin empresa, las consultas fallan (`MissingTenantContext`) salvo en la conexión de plataforma.
- Row Level Security de PostgreSQL como segunda barrera: el rol `agente_app` solo ve filas con `tenant_id = app_current_tenant_id()`. Toda tabla nueva con `tenant_id` debe llamar `RowLevelSecurity::enableForTable()` en su migración; un test lo verifica.
- `users` es la excepción: se lee antes de conocer la empresa (login), así que la aíslan el scope y las policies.
- Roles por empresa: **Administrador** (gestiona usuarios y ve todos los agentes de su empresa con todos los permisos) y **Lector** (solo los agentes asignados en `agent_user`, con permisos por agente: leads y conversaciones, editar leads, acciones, estadísticas, teléfonos completos y exportar).
- **La base de n8n no tiene empresas ni RLS**: el único aislamiento al leerla es `AgentAccess`, que da los Phone Number ID que el usuario puede ver. Toda lectura de `AgentData` recibe esa lista; nunca consultar la conexión `agentes` sin ella.
- El superadmin entra a una empresa en **modo soporte** (queda auditado); desde la ficha de la empresa, "Usuarios y accesos" lo lleva directo a sus usuarios.
- **Guía de alta** (`/admin/guide`): la guía para sumar un cliente, con enlaces a n8n, Meta y el portal. El texto es `resources/guias/alta-de-cliente.md`, copia de `docs/alta-de-cliente.md` del proyecto de n8n: se edita allá y se vuelve a copiar (`tests/Feature/Admin/GuideTest.php` avisa si quedaron distintas).
- Puede haber varios superadministradores: se crean en **Administradores** (`/admin/superadmins`), reciben un correo para definir su contraseña y cualquiera puede quitar a los demás, nunca a sí mismo. El portal no usa autenticación en dos pasos (se quitó el 2026-12-30).
- Se auditan las vistas y cambios de leads, los cambios del embudo y las exportaciones (`audit_logs`).

## Comandos

```sh
./vendor/bin/pest            # tests (PostgreSQL agente_atc_test; las tablas de n8n se crean desde tests/Fixtures)
composer lint                # Pint
./vendor/bin/phpstan analyse
npm run types:check && npm run check
```

## Producción

https://agent.codexpy.com, en el VPS 200.58.105.211 (Ferozo, SSH 5221). Código en `/home/codexpy/agent-app`, docroot `/home/codexpy/public_html/agent`, workers con systemd `agent-horizon`, secretos en `/root/.agent-secrets`. El bundle se compila en la Mac (el servidor no tiene Node). Datos de acceso en `.deploy.env` (no versionado).

Desplegar: `bash bin/deploy.sh` (compila, sube con rsync sin tocar `.env`, `storage` ni `vendor`, migra, corre RoleSeeder, cachea y reinicia Horizon; `composer install` solo si cambió `composer.lock`).

Primera puesta del portal (hecha el 2026-11-22; queda como referencia):

1. En la base `agentes` del servidor: aplicar `deploy/agentes-schema.sql` del proyecto n8n (agrega `contactos` y `eventos`) y crear el rol `portal_lector` (instrucciones al final de ese archivo).
2. En el `.env` del portal: `AGENTES_DB_*` con ese rol, y `APP_NAME="Portal de agentes"`.
3. `php artisan migrate --database=pgsql_owner --force`: borra las tablas del antiguo canal de WhatsApp (`channels`, `contacts`, `conversations`, `messages`) y `plans`, y convierte los roles supervisor/asesor en Lector.
4. `php artisan db:seed --class=RoleSeeder --database=pgsql_admin --force`.
5. En `/admin/agents`, registrar cada agente de n8n con su workflow ID y Phone Number ID, y asignarlo a su empresa.

Créditos de IA (una vez, antes del primer deploy con la función):

1. En la base `agentes`: aplicar de nuevo `deploy/agentes-schema.sql` del proyecto n8n (crea `consumos`, `consumo_control` y `cupos_credito`) y, como superusuario, `GRANT INSERT, UPDATE, DELETE ON cupos_credito TO portal_lector;` (los `SELECT` ya los cubre el `ALTER DEFAULT PRIVILEGES`; si la tabla la creó otro rol, también `GRANT SELECT ON consumos, consumo_control, cupos_credito TO portal_lector;`).
2. Desplegar el portal. No hay migraciones: el cupo vive en `tenants.settings`.
3. `php artisan agents:sync-credit-quotas` en el servidor (con el `PHP_INI_SCAN_DIR` de siempre) para copiar los cupos existentes.

### Difusiones de WhatsApp (desde 2026-12-19)

Sección "Difusiones WhatsApp": plantillas de Meta, envío de una plantilla a todos los leads o a un grupo por etiquetas, y resultados (entregado, leído, respondió, sentimiento de la respuesta). Para activarla en el servidor:

1. En la base `agentes`: aplicar de nuevo `deploy/agentes-schema.sql` del proyecto n8n (crea `estados_mensaje`) y, como superusuario, `GRANT INSERT ON n8n_chat_histories TO portal_lector; GRANT USAGE ON SEQUENCE n8n_chat_histories_id_seq TO portal_lector;` (el portal guarda en la memoria del agente el mensaje que envió). Si la tabla la creó otro rol, también `GRANT SELECT ON estados_mensaje TO portal_lector;`.
2. En n8n: `Entrada WhatsApp` con el parche `bin/parche-estados.py` y publicada (guarda los estados de los mensajes). Sin esto las difusiones se envían, pero quedan en "Enviado".
3. `bash bin/deploy.sh` (corre la migración `create_broadcasts_tables`).
4. En `.env` del servidor: `ANTHROPIC_API_KEY` para el análisis de las respuestas (opcional) y `php artisan config:cache`.
5. En `/admin/agents`, en cada agente: **WABA ID** y **token de Meta** (usuario del sistema con `whatsapp_business_management` y `whatsapp_business_messaging`).
6. En Usuarios, dar el permiso "Difusiones de WhatsApp" a los lectores que lo necesiten (los administradores de la empresa ya lo tienen).

Meta cobra cada mensaje de plantilla entregado, según la categoría y el país del destinatario, a la cuenta de WhatsApp Business del cliente.

### Módulos opcionales por empresa

Pantalla `/admin/tenants/{empresa}/modules`. En producción desde el 2026-12-30 (`MODULOS_DB_USERNAME` y `MODULOS_DB_PASSWORD` ya están en el `.env` del servidor). En un servidor nuevo, antes de desplegarla: crear el rol `portal_modulos` y aplicar `deploy/modulos-schema.sql` del proyecto n8n (pasos en su `docs/alta-de-cliente.md`, 5 ter), y cargar `MODULOS_DB_USERNAME` y `MODULOS_DB_PASSWORD` en el `.env`. El deploy corre la migración `allow_shared_agent_workflow`, que permite repetir el workflow del agente común. Si falta algo de esto, el resto del portal sigue funcionando y al guardar un agente aparece un aviso.

Con los módulos Catálogo o Calificación activos, los administradores de la empresa ven **Catálogo** (`/catalog`) y **Datos a pedir** (`/lead-fields`). Las fotos del catálogo se guardan en `storage/app/public`: correr `php artisan storage:link` una vez en el servidor. Si se cargan en n8n conversaciones con fecha vieja, `php artisan leads:resync` hace que los leads se vuelvan a leer completos.
