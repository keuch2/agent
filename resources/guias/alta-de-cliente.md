# Alta de un cliente nuevo

Procedimiento para poner en marcha los agentes de un cliente: WhatsApp y, si lo contrata, Facebook e Instagram.

Desde el 2026-12-06 hay **una sola app de Meta para todos los clientes, en el Meta Business verificado de Mister Co.** (es el que se usa siempre, también para clientes de otras empresas). Meta admite un solo webhook por app, así que cada canal tiene un workflow de entrada común que recibe los mensajes de todos los números y páginas y llama al agente de cada cliente:

- **Entrada WhatsApp** (`workflows/entrada-whatsapp.json`, ID `EntradaWhatsApp1`): elige el agente por `phone_number_id` (tabla `AGENTES` del nodo **Elegir agente**).
- **Entrada Facebook e Instagram** (`workflows/entrada-meta.json`, ID `EntradaMeta00001`): elige el agente por el ID de la página o de la cuenta de Instagram (tabla `AGENTES` del nodo **Normalizar**).

Los agentes no tienen webhook propio: los llama la entrada, y por eso **tienen que estar publicados**. La app común es la de WhatsApp de Mister Co. (cuenta mistercorp), y su agente ya pasó a la entrada el 2026-12-06.

## Enlaces

**n8n, donde viven los agentes**

- [Editor de n8n](https://agentic.codexpy.com/home/workflows): todos los workflows.
- [Entrada WhatsApp](https://agentic.codexpy.com/workflow/EntradaWhatsApp1): la tabla `AGENTES` está en el nodo *Elegir agente*.
- [Entrada Facebook e Instagram](https://agentic.codexpy.com/workflow/EntradaMeta00001): la tabla `AGENTES` está en el nodo *Normalizar*.
- [Plantilla del agente de WhatsApp](https://agentic.codexpy.com/workflow/PlantillaAgente1): la que se duplica para cada cliente nuevo. No se publica.
- [Agente WhatsApp - Mister Co.](https://agentic.codexpy.com/workflow/AgenteMisterCo01) y [Agente Facebook e Instagram - Mister Co.](https://agentic.codexpy.com/workflow/MetaMisterCo0001).
- [Agente WhatsApp común](https://agentic.codexpy.com/workflow/AgenteComun00001), para clientes sin workflow propio.
- [Credenciales](https://agentic.codexpy.com/home/credentials) y [ejecuciones](https://agentic.codexpy.com/home/executions).

**Portal, lo que ve cada cliente**

- [Empresas](https://agent.codexpy.com/admin/tenants): alta de la empresa, sus usuarios, su cupo de créditos y sus módulos.
- [Agentes](https://agent.codexpy.com/admin/agents): qué workflow y qué números son de cada empresa.
- [Administradores](https://agent.codexpy.com/admin/superadmins) y [correo del portal](https://agent.codexpy.com/admin/settings/mail).

**Meta**

- [App común de Mister Co.](https://developers.facebook.com/apps/1154273077547313/dashboard/) y [todas las apps](https://developers.facebook.com/apps/).
- [Configuración del negocio](https://business.facebook.com/settings) (socios, páginas, cuentas de WhatsApp) y [usuarios del sistema](https://business.facebook.com/settings/system-users) (token permanente).
- WhatsApp Manager: [cuenta](https://business.facebook.com/wa/manage/home/), [números](https://business.facebook.com/wa/manage/phone-numbers/) (ahí está el Phone Number ID) y [plantillas](https://business.facebook.com/wa/manage/message-templates/).
- [Explorador de la API Graph](https://developers.facebook.com/tools/explorer/) y [depurador de tokens](https://developers.facebook.com/tools/debug/accesstoken/).

**Claves de IA**

- [Claude](https://platform.claude.com/settings/keys), para los agentes.
- [OpenAI](https://platform.openai.com/api-keys), solo para transcribir audios.

## 1. Datos a pedir al cliente

- Acceso de socio (partner) de Mister Co. a su Meta Business: su cuenta de WhatsApp, y su página de Facebook y su cuenta de Instagram si contrata esos canales.
- Número de WhatsApp para el agente. No puede estar en uso en la app común de WhatsApp o WhatsApp Business; si lo está, hay que darlo de baja ahí antes de registrarlo en la API.
- Para Instagram: cuenta profesional vinculada a la página de Facebook, con **Permitir acceso a los mensajes** activado (Instagram > Configuración > Mensajes y respuestas > Herramientas conectadas).
- Información del negocio para el agente: qué ofrece, horarios, dirección, medios de pago, precios informables y preguntas frecuentes.
- Email y número de WhatsApp de la persona que va a recibir las derivaciones.

## 2. App de Meta común (una sola vez)

1. En [developers.facebook.com](https://developers.facebook.com/apps/), con el Meta Business **verificado** de Mister Co., usar la app de WhatsApp de Mister Co. (o crear una de tipo Business) y agregarle los productos WhatsApp, Messenger e Instagram (API con inicio de sesión de Facebook).
2. En App settings > Basic: anotar **App ID** y **App Secret**, cargar la URL de política de privacidad y pasar la app a modo **Live**.
3. **App Review**: pedir acceso avanzado a `whatsapp_business_messaging`, `whatsapp_business_management`, `pages_messaging`, `pages_manage_metadata`, `pages_read_engagement`, `pages_manage_engagement`, `pages_read_user_content`, `pages_show_list`, `instagram_basic`, `instagram_manage_messages`, `instagram_manage_comments` y `business_management`. Sin acceso avanzado, Facebook e Instagram solo funcionan con personas que tienen un rol en la app.
4. En [Meta Business > Usuarios del sistema](https://business.facebook.com/settings/system-users): crear un usuario del sistema administrador, asignarle la app y generar un **token permanente** con esos permisos.
5. Credenciales en n8n (una sola vez):
   - **WhatsApp OAuth API** "App Mister Co.": Client ID = App ID, Client Secret = App Secret. Va en el disparador de **Entrada WhatsApp**.
   - **WhatsApp API** "WhatsApp Mister Co.": token permanente y el WhatsApp Business Account ID. Va en los nodos de envío de cada agente.
   - **Facebook Graph API (App)** "App Mister Co.": Access Token = `APP_ID|APP_SECRET` y App Secret (valida la firma de Meta). Va en los dos disparadores de **Entrada Facebook e Instagram**, que además llevan el App ID.
   - **Anthropic API** y **SMTP**, compartidas por todos los agentes.
6. Importar y publicar las dos entradas. n8n registra el webhook de la app al publicarlas.

## 3. WhatsApp del cliente

1. Sumar el número a la app: registrarlo en la cuenta de WhatsApp de Mister Co., o en la del cliente compartida con Mister Co. como socio. En ese caso, asignar esa cuenta al usuario del sistema y suscribirla a la app (una vez por cuenta):
   `curl -X POST "https://graph.facebook.com/v21.0/WABA_ID/subscribed_apps" -H "Authorization: Bearer TOKEN_PERMANENTE"`
   Anotar el **Phone Number ID** ([WhatsApp Manager](https://business.facebook.com/wa/manage/phone-numbers/) o API Setup).
2. Duplicar "PLANTILLA - Agente WhatsApp con derivación" y renombrar la copia: `Agente WhatsApp - NOMBRE DEL CLIENTE`.
   En producción la [plantilla](https://agentic.codexpy.com/workflow/PlantillaAgente1) está al día desde el 2026-12-30, sin publicar: se duplica desde el editor (menú del workflow → **Duplicate**) y nunca se publica ni se edita ella misma. Si cambia en el repositorio, volver a importarla desde el servidor con sus credenciales (así se hizo: la copia anterior quedó en `/root/PlantillaAgente1.bak-20261230-2035.json`).
3. En el nodo **Datos del cliente**, completar `negocio`, `info_negocio`, `email_derivacion`, `whatsapp_derivacion` (número con código de país, sin el signo +), `horas_pausa` (cuántas horas queda en silencio el agente después de derivar; por defecto 24), `mensaje_pausa`, `minutos_seguimiento` (si el agente hizo una pregunta y el cliente no responde en ese tiempo, se le escribe una vez; por defecto 5) y `mensaje_seguimiento`.
   La credencial **Postgres agentes** (memoria y pausas) ya viene asignada.
4. En producción la plantilla ya trae asignadas las credenciales comunes, y la copia las hereda: alcanza con revisarlas. Si faltan: asignar "WhatsApp Mister Co." en **Responder al cliente**, **Solo texto**, **Aviso de pausa**, **Enviar seguimiento** y **Avisar por WhatsApp**; Anthropic en **Modelo Claude** y SMTP en **Avisar por email** (cambiar el remitente `agente@ejemplo.com` por la cuenta real).
5. En **Settings** del workflow, verificar que **Error Workflow** sea "Errores de agentes" (viene de la plantilla).
6. Publicar el agente. Después, en [**Entrada WhatsApp**](https://agentic.codexpy.com/workflow/EntradaWhatsApp1) > **Elegir agente**, agregar `'PHONE_NUMBER_ID': 'ID_DEL_WORKFLOW'` en `AGENTES` y publicar la entrada.

## 4. Facebook e Instagram del cliente

1. En [Meta Business](https://business.facebook.com/settings), asignar la página y la cuenta de Instagram del cliente al usuario del sistema. Sacar el token de la página (no vence): `GET https://graph.facebook.com/v21.0/PAGE_ID?fields=access_token,instagram_business_account` con el token permanente. Ahí también aparece el ID de la cuenta de Instagram.
2. Suscribir la página a la app (una vez): `curl -X POST "https://graph.facebook.com/v21.0/PAGE_ID/subscribed_apps?subscribed_fields=messages,feed" -H "Authorization: Bearer TOKEN_DE_LA_PAGINA"`.
3. Crear la credencial **Facebook Graph API** "Página CLIENTE" con el token de la página. Tiene que ser el token **de la página** (el `access_token` del punto 1), no el del usuario del sistema: con ese, Meta rechaza los envíos de Messenger e Instagram. Para comprobarlo, `GET /me` con el token tiene que devolver el ID de la página. Lo más simple: pegar en la credencial el token del usuario del sistema y correr en el servidor `python3 bin/token-pagina.py --credencial ID_CREDENCIAL --pagina PAGE_ID`, que lo cambia por el de la página. Lo mismo al renovar el token o sumar permisos: mientras la credencial tenga el token del usuario del sistema, los envíos fallan con "Object with ID 'me' does not exist" (pasó el 2026-12-07).
4. Generar el agente desde el de WhatsApp del cliente (hereda prompt, datos y credenciales de Anthropic y SMTP; en producción, desde un export):
   `python3 bin/generar-agente-meta.py ORIGEN.json clientes/meta-CLIENTE.json --id ID_FIJO_16_CARACTERES --cliente "CLIENTE" --phone-number-id PHONE_NUMBER_ID_DEL_WHATSAPP`
   El `phone_number_id` del WhatsApp hace que el portal muestre estas conversaciones en el mismo agente y que los créditos salgan del mismo cupo.
5. Importarlo, asignar "Página CLIENTE" en **Leer datos**, **Responder al cliente**, **Responder en público**, **Solo texto**, **Aviso de pausa** y **Enviar seguimiento**, revisar `respuesta_publica` en **Datos del cliente** y publicarlo.
6. En [**Entrada Facebook e Instagram**](https://agentic.codexpy.com/workflow/EntradaMeta00001) > **Normalizar**, agregar `'PAGE_ID': 'ID_DEL_WORKFLOW'` y `'ID_INSTAGRAM': 'ID_DEL_WORKFLOW'` en `AGENTES` y publicar la entrada.

Mientras la app no tiene acceso avanzado, Meta no envía los avisos de comentarios (los mensajes privados sí llegan, para cuentas con rol en la app). `bin/procesar-comentarios.py`, en el servidor, lee los comentarios recientes y los entrega firmados a la entrada, como si los mandara Meta (sirvió para grabar el video de App Review). Con `--enviar --cada 20 --horas 4`, lanzado con `systemd-run --unit=comentarios -p WorkingDirectory=/opt/n8n /usr/bin/python3 bin/procesar-comentarios.py …`, revisa solo cada 20 segundos durante 4 horas (`journalctl -u comentarios -f` para verlo, `systemctl stop comentarios` para cortarlo). Cada revisión hace unas 10 llamadas a la API de Meta: no dejarlo corriendo sin necesidad.

Cómo atiende: los mensajes privados siguen el mismo flujo que WhatsApp (pausa, créditos, derivación, seguimiento a los 5 minutos). Los comentarios pasan primero por **Clasificar comentario**: si no son una consulta (elogios, emojis, etiquetas) no se responden y queda el evento `comentario_ignorado`. Si lo son, la respuesta del agente va por mensaje privado y en el comentario se publica `respuesta_publica`. Para los comentarios no hay seguimiento: Meta permite un solo mensaje privado por comentario hasta que la persona responda. En el portal, estos contactos aparecen como "Facebook" o "Instagram" en lugar del teléfono.

## Pasar un agente existente a la app común

Para un agente que todavía tiene su propio WhatsApp Trigger (Mister Co.): sumar su número a la app común (punto 3.1), exportar el workflow, aplicar `python3 bin/parche-entrada-comun.py` (cambia el disparador por "Mensaje de WhatsApp"), importarlo, asignar la credencial "WhatsApp Mister Co." en los envíos, publicarlo y agregar su `phone_number_id` en **Entrada WhatsApp**. Mientras el número siga en una app aparte, no hace falta tocar nada. **Si la app común es la misma app de WhatsApp que ya usa ese agente**, el cambio se hace junto con la publicación de **Entrada WhatsApp**: dos disparadores de WhatsApp en la misma app se pisan el webhook.

## 5. Prueba

1. Escribir al número del agente desde otro teléfono y verificar que responde.
2. Pedir un presupuesto: el agente tiene que hacer algunas preguntas (qué necesita, para qué empresa, plazos, nombre) antes de derivar. Pedir hablar con una persona: tiene que derivar enseguida. En ambos casos verificar que llega el email de derivación con el resumen y el enlace al chat.
3. Enviar un audio o una imagen y verificar el mensaje "solo texto".
4. Revisar la ejecución en n8n (pestaña Executions) si algo falla.

## 5 bis. Portal de clientes (agent.codexpy.com)

El cliente ve las estadísticas, conversaciones y acciones de su agente en el portal (proyecto `var/www/agent`). Para habilitarlo:

1. En [`/admin/tenants`](https://agent.codexpy.com/admin/tenants) del portal, crear la empresa si no existe (el primer administrador recibe un correo para definir su contraseña) y cargar su horario de atención.
2. En [`/admin/agents`](https://agent.codexpy.com/admin/agents), registrar el agente: ID del workflow (por ejemplo `AgenteMisterCo01`) y Phone Number ID del número (el del nodo WhatsApp Trigger o WhatsApp Manager). Al pasar al número definitivo, agregar el nuevo Phone Number ID al mismo agente y dejar el anterior.
3. El administrador de la empresa (o el superadmin en "Usuarios y accesos") invita a los demás usuarios y elige qué agentes ve cada lector.
4. Si el cliente tiene un abono con cupo, cargar "Créditos de IA por mes" en la empresa (1 crédito = US$0,01 de costo de la API; vacío = sin límite). Al agotarse, el agente deriva todas las consultas a una persona hasta el día 1.
5. Para que el cliente pueda crear plantillas y enviar difusiones de WhatsApp desde el portal: en el mismo formulario del agente, cargar el **WABA ID** de su cuenta de WhatsApp Business (WhatsApp Manager → Configuración de la cuenta) y un **token de Meta** de usuario del sistema con los permisos `whatsapp_business_management` y `whatsapp_business_messaging` sobre esa cuenta. El token queda cifrado y no se vuelve a mostrar. Los estados de los mensajes (entregado, leído, fallido) llegan por **Entrada WhatsApp**, sin configurar nada por cliente. Meta le cobra al cliente cada mensaje de plantilla entregado.

Los datos salen de los nodos `Registrar …` de la plantilla (contactos y eventos) y de la memoria. Si el workflow del cliente se creó antes de esos nodos, agregarlos con `python3 bin/parche-eventos.py` sobre un export (ver CLAUDE.md, editar un workflow de producción).

## 5 ter. Módulos opcionales

Funciones que se activan por empresa. Nacen apagadas: **una empresa sin módulos se atiende igual que siempre**. Solo las activa Mister Co., y solo valen para WhatsApp.

### Activar o apagar

1. En el portal, [`/admin/tenants`](https://agent.codexpy.com/admin/tenants) → la empresa → **Módulos**. Tildar el módulo, completar sus datos y guardar.
2. Rige desde el próximo mensaje. No hay que tocar ni publicar nada en n8n, siempre que el agente tenga el parche de módulos (ver abajo) o sea el agente común.
3. Si a un módulo activado le falta algo que necesita (otro módulo o un dato), la pantalla lo avisa y el agente sigue como si ese módulo estuviera apagado.

| Módulo | Qué hace | Qué se configura |
|---|---|---|
| **Mensajes seguidos** | Junta los mensajes que la persona manda uno atrás del otro y responde una sola vez. Si escribe mientras se le está respondiendo, espera y contesta después, en orden. | Segundos de espera después del último mensaje (1 a 30; por defecto 8) y espera máxima si sigue escribiendo (5 a 60; por defecto 30). La espera se suma a la demora de cada respuesta. |
| **Audios** | Pasa a texto los audios de la persona y los atiende como un mensaje escrito; la respuesta va por escrito. Si un audio no se puede escuchar, le pide que escriba. | Duración máxima de un audio (1 a 30 minutos; por defecto 5) y el mensaje para cuando no se puede escuchar. |
| **Catálogo** | El agente consulta los productos, variantes, precios y stock de la empresa y manda sus fotos o fichas en PDF. Lo que no está cargado, dice que no lo tiene. | Nada en la pantalla de módulos. La empresa carga los productos en **Catálogo** del portal (a mano o importando una planilla). No funciona hasta que haya al menos un producto. |
| **Calificación** | El agente pide de a uno los datos que la empresa define (nombre, tipo de cliente, zona…), los guarda en el lead y anota si la persona llegó por un anuncio. | Nada en la pantalla de módulos. La empresa define los datos en **Datos a pedir** del portal. No funciona hasta que haya al menos uno. |
| **Pedidos y presupuestos** | El agente arma el pedido, le muestra el resumen a la persona y lo toma recién cuando lo confirma. Después avisa al equipo y deja la conversación con una persona. | Cómo se llama (pedido, presupuesto, reserva…) y qué pedirle a la persona antes de armarlo (por defecto, dirección de entrega y forma de pago). |
| **Reparto entre vendedores** | Cuando el agente deriva una conversación, la asigna a un vendedor y le avisa por email y por WhatsApp, con los datos de la persona y lo que pidió. | Días que una persona conserva su vendedor (por defecto 180; 0 = se reparte siempre), y la plantilla de WhatsApp para el aviso con su idioma (vacía: solo email). La empresa carga vendedores y reglas en **Vendedores** del portal. No funciona hasta que haya al menos un vendedor. |
| **Derivación por tema** | El agente clasifica cada derivación en un tema de la empresa (ventas, reclamos…). Cada tema puede avisar a un email distinto o, con Reparto, ir a ciertos vendedores. | Nada en la pantalla de módulos. La empresa carga los temas en **Temas** del portal. No funciona hasta que haya al menos uno. |
| **Seguimiento** | Si la persona deja de responder, el agente le vuelve a escribir en los plazos y con los mensajes de la empresa. Reemplaza al seguimiento de minutos. | Horario de envío (por defecto 8 a 20), y máximo de mensajes con plantilla por día y por número (por defecto 250). La empresa carga los pasos en **Seguimiento** del portal. No funciona hasta que haya al menos uno. |
| **Recompra** | Cuando pasan los días configurados desde la última compra de una persona, avisa a su vendedor y, si hay plantilla, le escribe a la persona. | Días desde la última compra (por defecto 30), si avisa al vendedor, y la plantilla para escribirle a la persona con su idioma. |
| **CRM** | En el portal: el lead cambia de etapa solo cuando el agente lo califica, le toma un pedido o lo deriva; queda el historial de etapas con fecha y autor; el vendedor marca la venta con su monto. | Nada. Es un módulo del portal: el agente no cambia ni pasa por el motor por tenerlo. |
| **Tablero de ventas** | En el Inicio del portal, una sección "Ventas" con lo que alimentan los demás módulos. | Precio por conversación que ve la empresa y su moneda (0: se muestra solo la cantidad). Es un módulo del portal. |

Con cualquier módulo activo, además, un aviso que Meta manda dos veces se responde una sola vez, y las personas que no muestran su teléfono (Meta manda un ID como `PY.123…`) reciben respuesta y tienen su propia memoria.

### Audios

- **Cómo llega al agente:** cada audio es una línea de texto que empieza con `[audio]`, en el orden en que se mandó, junto con los textos del mismo turno. Así queda también en la memoria, y el portal lo muestra con un micrófono. El agente sabe que es una transcripción y, si un dato importante no queda claro (nombres, números, cantidades), pide que se lo confirmen por escrito.
- **Cuándo pide que escriba** (sin llamar a Claude): si falla la descarga o la transcripción, si el audio pasa la duración máxima, si no tiene palabras o si viene en un formato que el servicio no acepta (`aac`, `amr`; los audios de voz de WhatsApp son Ogg Opus y sí se aceptan). Si en el mismo turno hay texto, el agente responde el texto y sabe que hubo algo que no pudo escuchar. Con más de 5 audios en un turno, los que sobran quedan sin transcribir.
- **Cuándo no se transcribe:** si la conversación está derivada a una persona (en pausa) o la empresa no tiene créditos.
- **Registro:** un evento `audio_transcrito` (con la duración) o `audio_fallido` (con el motivo) por audio, en `eventos`. Una falla del servicio no manda email: revisar esos eventos si un cliente avisa que no le entienden los audios.
- **Costo:** se suma al consumo de la respuesta, por minuto de audio (`gpt-transcribe`, US$0,0045 el minuto: un audio de un minuto son 0,45 créditos). La tarifa está en *Calcular consumo* de `Consumo de IA`. La duración se lee del propio archivo; en formatos que no son Ogg Opus se estima por el tamaño.
- **El audio no se guarda:** `Transcribir audio` no guarda sus ejecuciones, y n8n borra el archivo del disco en su limpieza siguiente (cada 15 minutos; cada 5 con `EXECUTIONS_DATA_PRUNE_HARD_DELETE_INTERVAL=5` en el `.env`, y siempre que `EXECUTIONS_DATA_PRUNE=true`). El texto sí queda, en la memoria de la conversación.
- **Servicio:** OpenAI, con una credencial **OpenAI** de n8n (solo la clave). Para cambiar de modelo, `--modelo-audio`; para cambiar de servicio, `AUDIO` en `bin/generar-modulos.py` y la tarifa en *Calcular consumo*.
- **Sin probar todavía:** con audios y claves reales. Las pruebas usan un Meta y un OpenAI simulados.

### Catálogo

- **Quién carga:** los administradores de la empresa, en **Catálogo** del portal (aparece cuando Mister Co. activa el módulo). Una fila por artículo que se vende; las filas con el mismo nombre son variantes de un producto (talle, color). El precio y el stock son opcionales: sin precio, el agente dice que no lo tiene cargado; sin stock, no habla de stock.
- **Planilla:** se importa como CSV (en Excel o Google Sheets: Guardar como → CSV), hasta 2.000 filas. Columnas: `codigo`, `nombre`, `variante`, `categoria`, `descripcion`, `precio`, `stock`, `imagen` y `archivo` (direcciones `https://`), `activo`. Reconoce los productos por el código: los que existen se actualizan y las columnas que el archivo no trae no se tocan. Opcional: dar de baja los que no están en el archivo.
- **Fotos y fichas:** JPG o PNG hasta 5 MB y PDF hasta 10 MB. Se guardan en el portal con una dirección pública, porque WhatsApp las baja de ahí. El agente las manda después de su respuesta, hasta tres por respuesta.
- **Qué hace el agente:** busca en el catálogo cada vez que habla de productos (no usa lo que recuerda de antes) y repite solo lo que encontró. Si nada coincide con todo lo pedido, muestra lo más parecido y aclara que lo demás no existe.

### Calificación

- **Datos a pedir:** hasta 20 por empresa, de tipo texto, número, sí o no, o una opción de una lista. Cada uno puede ser obligatorio y llevar una indicación para el agente ("preguntalo recién cuando pida precios"). La clave interna sale del nombre y no cambia aunque se edite.
- **Qué hace el agente:** guarda un dato apenas la persona lo dice, pide los que faltan de a uno sin frenar la consulta y no vuelve a pedir lo que ya tiene. Lo que no cumple el tipo (una opción que no está en la lista) no se guarda y vuelve a preguntarlo.
- **Calificado:** cuando están todos los obligatorios queda la fecha en la ficha y un evento `calificado`. La Parte 6 (CRM) lo va a usar para mover el lead de etapa.
- **Origen:** si el primer mensaje llegó desde un anuncio o una publicación de Meta, se guarda su título y su enlace, el agente lo tiene en cuenta y el lead lo muestra ("Llegó desde"). Se guarda con cualquier módulo activo.
- **En el portal:** la ficha del lead muestra "Datos que tomó el agente".

### Pedidos y presupuestos

- **Con Catálogo activo:** los items son productos del catálogo, con su precio de ese momento y el total. Si el stock cargado no alcanza, el resumen lo avisa ("el equipo confirma la disponibilidad"); el stock **no se descuenta**. Un item sin precio deja el total "a confirmar".
- **Sin Catálogo** (servicios): el agente anota lo que se pide con sus palabras, sin precios. Sirve como pedido de presupuesto.
- **Confirmación:** al armarlo queda como borrador (uno por persona; rearmarlo lo reemplaza). Solo se toma con una respuesta de la persona posterior al resumen: aunque el modelo intente confirmarlo en el mismo mensaje, la base lo rechaza. Al tomarlo recibe su número (correlativo por empresa), queda un evento `pedido_tomado` y el agente deriva la conversación con `##DERIVAR## Pedido N° …`, así que llega el email de siempre y el agente se pausa para esa persona.
- **Repetidos:** confirmar dos veces no crea otro pedido; pedir lo mismo que ya se tomó en las últimas 24 horas no se arma hasta que la persona diga que quiere otro igual; y un aviso repetido de Meta no se atiende dos veces.
- **En el portal:** **Pedidos** (quien puede ver las conversaciones del agente) con los tomados, los que quedaron sin confirmar y los descartados; y en la ficha del lead, lo que se le tomó.

### Reparto entre vendedores y temas

- **Cuándo se asigna:** cada vez que el agente deriva (la persona pide hablar con alguien, un reclamo, un pedido tomado, sin créditos). En este orden:
  1. una regla del **tema** de la derivación;
  2. el **vendedor que ya tenía** la persona, si se le asignó hace menos de los días configurados (aunque esté fuera de horario);
  3. las demás **reglas**, en su orden: por país (código con el que empieza el teléfono) o por un dato de la persona (zona, tipo de cliente…);
  4. **por turno** entre todos los que están en horario: va al que hace más tiempo no recibe una;
  5. si no hay nadie en horario, por turno igual, y el aviso lo dice.
  Dentro de una regla también se reparte por turno. Una persona tiene un solo vendedor a la vez.
- **Vendedores:** nombre, email y/o WhatsApp, horario (días y horas, en la zona horaria de la empresa) y, si entra al portal, su usuario. Borrar un vendedor lo saca de las reglas, y sus contactos se reparten de nuevo cuando vuelvan a escribir.
- **Qué recibe el vendedor:** el email de siempre, a su dirección (ya no a la del negocio), con el nombre, el teléfono, el enlace para abrir el chat, el resumen, "Asignado a", los datos que tomó el agente y el pedido si se acaba de tomar. Si no tiene email va a la dirección del negocio.
- **WhatsApp al vendedor:** siempre con plantilla, porque el vendedor casi nunca le escribió al número en las últimas 24 horas. Sirve la plantilla `aviso_derivacion` del punto 6 (dos variables: quién es y el resumen): crearla en la cuenta de WhatsApp de la empresa y escribir su nombre en el módulo. Sin plantilla configurada, o si el envío falla, el email sale igual; la falla queda como evento `aviso_whatsapp`.
- **Temas:** el agente escribe el tema al comienzo del resumen (`##DERIVAR## [tema: reclamos] …`); un tema que no existe se ignora. Sin Reparto, un tema con email manda el aviso ahí y los demás van al email del negocio.
- **Registro:** evento `asignado` con el vendedor y el motivo, y la ficha del lead muestra "Vendedor asignado".
- **Si falla:** el aviso va al email del negocio y la conversación se pausa, como sin módulos.

### CRM, vendedores y exportación (portal)

- **Dónde se ve:** el CRM no suma un menú ni cambia la lista de Leads. Está dentro de cada lead (entrando desde Leads: **Venta** arriba de todo en la ficha e **Historial de etapas** más abajo), en Leads → *Editar embudo* y en Usuarios.
- **Ficha:** un lead nuevo ya trae el nombre de perfil de WhatsApp como nombre y su número como teléfono de contacto. El equipo puede cambiarlos y no se vuelven a pisar. El teléfono de contacto solo lo ve quien tiene el permiso "Teléfonos completos".
- **Etapas:** cada agente tiene su embudo, que el administrador de la empresa edita en Leads → *Editar embudo*. Con CRM activo, un agente que todavía no tenía embudo nace con: Nuevo, Calificado, Pedido tomado, Derivado, Vendido y No concretado. En cada etapa en curso se elige qué lleva un lead ahí: que el agente lo califique (tiene todos los datos obligatorios), le tome un pedido o lo derive. **Un agente que ya tenía embudo conserva el suyo**: hay que entrar a *Editar embudo* y elegirlo en cada etapa, o no se mueve nada solo.
- **Cómo se mueve:** el portal lee los eventos de n8n (`calificado`, `pedido_tomado`, `aviso_email`) cuando alguien abre Leads o Pedidos, cada evento una sola vez. Un lead solo avanza; uno cerrado (vendido o no concretado) se reabre si el agente le toma otro pedido o lo deriva de nuevo.
- **Historial:** cada cambio de etapa queda con fecha, autor ("Agente" o el nombre del usuario) y nota. Se guarda siempre; se muestra en la ficha del lead con CRM activo.
- **Cambiar la etapa de varios leads:** en Leads, tildar los leads (o "Seleccionar los N de este filtro") y tocar **Cambiar etapa**. Cada uno queda con el cambio en su historial. No hace falta el módulo CRM. Aparece cuando la lista es de un solo agente, porque cada agente tiene su embudo.
- **Venta:** arriba de todo en la ficha del lead, **Marcar venta** pide el monto (en la moneda de la empresa) y pasa el lead a la etapa ganada; un lead puede tener varias ventas. **No se concretó** pide el motivo. Hace falta el permiso "Editar leads".
- **Responsable:** con Reparto, el lead queda a nombre del usuario del portal vinculado al vendedor asignado (campo *Usuario del portal* del vendedor).
- **Rol Vendedor:** en Usuarios. Como el Lector, ve solo los agentes que se le asignan; por agente se puede tildar **Solo los leads de los que es responsable**: entonces ve únicamente sus leads, sus conversaciones y sus pedidos (también al exportar), no puede pasarle un lead a otro, y no ve acciones, estadísticas ni difusiones de ese agente. El rol se crea con el `RoleSeeder`, que el deploy del portal ya corre.
- **Exportar** (permiso "Exportar"): leads y conversaciones, como siempre, y ahora pedidos (una fila por item). Son CSV que Excel abre directo.
- **Moneda:** la de `modulos.empresas.moneda` (por defecto PYG). Todavía se cambia por SQL.

### Seguimiento y recompra

Los manda el workflow **Envíos programados** (`EnviosProgram001`), cada 5 minutos. Qué toca mandar lo decide la base (`modulos.tomar_envios()`); el workflow solo envía y anota el resultado.

- **Cuándo empieza un seguimiento:** después de una respuesta del agente que termina en pregunta y no derivó. Con este módulo el agente ya no manda el seguimiento de minutos de la plantilla.
- **Pasos:** cada uno tiene un plazo (desde la respuesta del agente el primero, desde el paso anterior los demás), un mensaje y, opcional, una plantilla. Dentro de las 24 horas del último mensaje de la persona va el mensaje como texto; después, WhatsApp solo admite la plantilla. Un paso sin plantilla que cae fuera de las 24 horas corta la secuencia. **La plantilla tiene que decir lo mismo que el mensaje y llevar una sola variable, el nombre de la persona**; hay que crearla y aprobarla en Meta antes.
- **Se corta** cuando la persona responde, se le toma un pedido, la conversación pasa a una persona, o pide que no le escriban.
- **Bajas:** una frase inequívoca ("no me escriban más", "baja", "stop") deja a la persona en `modulos.bajas`; el agente también puede anotarla (acción `no_contactar`). No recibe más seguimientos ni mensajes de recompra. Si vuelve a escribir, se la atiende igual. Para revertirla: `DELETE FROM modulos.bajas WHERE telefono = '…'`.
- **Límite diario:** cuenta los mensajes con plantilla por número y por día (en la zona horaria de la empresa). Al llegar al máximo, los que faltan salen al día siguiente. Ponerlo por debajo del límite de mensajes de la cuenta de WhatsApp de la empresa: Meta lo aplica a todo el negocio, no a cada número.
- **Sin repetidos:** cada paso se manda una vez por secuencia. Un envío que falla no se reintenta (queda como evento `seguimiento` con `ok: false`), para no arriesgar un mensaje doble.
- **Lo enviado queda en la conversación** (la memoria del agente), así el agente sabe qué se le escribió cuando la persona responde, y el portal lo muestra.
- **Recompra:** la última compra de cada persona sale de las ventas marcadas en el portal, del historial importado (**Recompra → Importar compras anteriores**: CSV con teléfono, fecha, monto y detalle) y, si la empresa no usa el CRM, de los pedidos tomados. Cuando se cumplen los días, una vez por compra: email y WhatsApp al vendedor asignado (o al email del negocio del agente común) y, con plantilla configurada, un mensaje a la persona. No se avisan compras que vencieron hace más de una semana, para que importar un historial viejo no dispare cientos de mensajes. Los avisos salen entre las 8 y las 20.
- **Costo:** estos mensajes no usan IA. Los que van con plantilla los cobra Meta.

### Tablero de ventas (portal)

Aparece en Inicio, debajo de las estadísticas de siempre, para quien tiene el permiso "Estadísticas". Usa el mismo período (7, 30 o 90 días) y cada bloque aparece solo si la empresa tiene el módulo que lo alimenta:

| Bloque | Qué muestra | Necesita |
|---|---|---|
| Esperando respuesta | Conversaciones de la última semana cuyo último mensaje es de la persona y lleva más de 15 minutos sin contestar. | Nada más |
| Seguimientos en curso | Personas a las que el agente les va a volver a escribir. | Seguimiento |
| Recompras cerca | Personas a las que les toca volver a comprar en los próximos 14 días, o ya les tocaba. | Recompra |
| Conversaciones del mes | Cantidad y, si hay precio cargado, el total a ese precio. | Nada más |
| Personas nuevas por día, por país y por origen | Cuántas escribieron por primera vez cada día del período; país por el código del teléfono; origen: anuncio, publicación o escribió directo. | Nada más |
| Personas nuevas por tipo | Reparto según el primer dato de tipo "una opción de una lista" que pide la empresa. | Calificación |
| Por vendedor | Personas asignadas, pedidos, ventas, monto vendido y conversión (ventas sobre asignadas). | Reparto o CRM (los pedidos, además, Pedidos) |

- **Qué es una conversación:** lo que una persona habla con el agente durante 24 horas. Se abre con un mensaje suyo; lo que escribe en las 24 horas siguientes es la misma conversación, y después de eso empieza otra. Una difusión que nadie contesta no cuenta.
- **Precio:** el que Mister Co. acuerda con la empresa, cargado en el módulo. La empresa ve ese precio y el total del mes, **no** el costo de Meta ni el de la IA. Es independiente de los créditos de IA, que siguen en su tarjeta y miden el costo interno.
- La demora de respuesta del agente ya está en las estadísticas de siempre ("Demora media de respuesta").

### Cómo usa el agente estos módulos

Con Catálogo o Calificación activos, el motor usa **Agente con acciones**: el mismo agente, con una herramienta (`Acciones`) que llama a `modulos.accion()` en la base. Qué acciones tiene y qué instrucciones recibe sale de `modulos.contexto()`, según los módulos que funcionan para esa empresa. El número y el teléfono los pone n8n, no el modelo: una acción solo ve datos de la empresa dueña del número. Si una acción falla, el agente sigue sin ese dato y queda un evento `modulos_error`; si falla la herramienta entera, contesta el agente de siempre.

### Si un módulo falla

- Antes de tener una respuesta: contesta el agente de siempre, sin módulos.
- Con la respuesta ya lista o enviada: no se genera otra, para no contestar dos veces.
- En los dos casos llega el email de "Errores de agentes" y queda un evento `modulos_error` en `eventos`.
- Si la base o las tablas de módulos no responden: contesta el agente de siempre.

### Agente común: cliente nuevo sin copiar la plantilla

`Agente común` (`AgenteComun00001`) atiende a varios clientes con los datos de la tabla `modulos.numeros`. Reemplaza los puntos 3.2 a 3.6: no hay workflow que duplicar ni entrada que publicar. Funciona con módulos o sin ellos.

1. En [`/admin/agents`](https://agent.codexpy.com/admin/agents) del portal, registrar el agente de la empresa con el ID de workflow `AgenteComun00001` y su Phone Number ID.
2. En el mismo agente, botón **Datos del negocio**: nombre, información del negocio, email y WhatsApp del equipo, e instrucciones propias (estas se usan solo con algún módulo activo). Rige desde el próximo mensaje. Quedan en `modulos.numeros.datos`; `horas_pausa`, `mensaje_pausa`, `minutos_seguimiento` y `mensaje_seguimiento` no tienen campo en la pantalla: sin ellos valen los de la plantilla, y se pueden cargar por SQL en ese mismo JSON.
   Los agentes con workflow propio también tienen ese botón, solo para las instrucciones propias.
3. Comprobar que el número **no** esté en `AGENTES` de **Entrada WhatsApp**: esa lista tiene prioridad.

El agente común usa una sola credencial de WhatsApp ("WhatsApp Mister Co."), con acceso a todos los números.

### Preparar un agente existente

`python3 bin/parche-modulos.py EXPORT.json` (idempotente) sobre un export, después importar y publicar. El agente de Facebook e Instagram de Mister Co. no se conecta: el script lo rechaza.

Dos cosas del agente se conservan cuando lo atiende el motor:

- **El aviso al equipo por WhatsApp.** En el motor es por cliente: lo manda solo si *Datos del cliente* trae `aviso_whatsapp` en `true` (plantilla `aviso_derivacion`, al número de `whatsapp_derivacion`). A un agente que ya avisaba, porque tiene activado el nodo *Avisar por WhatsApp*, el parche le agrega ese dato. Para apagarlo después: ponerlo en `false` ahí y desactivar el nodo, que es el que usa el agente cuando no pasa por el motor.
- **El modo administrador** (sección 6). Si el agente lo tiene, el parche lo vuelve a acomodar para que conviva con los módulos.

### Primera puesta en producción (hecha el 2026-12-30)

Quedó así: esquema `modulos` y usuario `portal_modulos` en la base `agentes`; los workflows `SeguimBreve00001`, `TranscribirAud01`, `EnviosProgram001`, `PrepararMensaj01`, `MotorModulos0001` y `AgenteComun00001` publicados; `Consumo de IA` y `Entrada WhatsApp` actualizados; el portal desplegado con sus tres migraciones. Ninguna empresa tiene módulos activos y los agentes de Mister Co. no se tocaron. Respaldo previo en el servidor: `/opt/n8n/backups/2026-12-30_1510.tar.gz` y `/root/respaldo-pre-modulos-2026-12-30_1510/` (las tres bases); la entrada y el consumo anteriores, en `/root/*.bak-20261230-1518.json`.

Para repetirlo en otro servidor, o volver a generar los workflows después de cambiar la plantilla:

- El servidor tiene Python 3.6: **los scripts de `bin/` se corren en la Mac** y se sube el JSON resultante. Los workflows generados se importan con `import:workflow --separate --input=CARPETA`; un export de producción (una lista), con `--input=ARCHIVO`.
- Credenciales de producción que usa `bin/generar-modulos.py`: `--anthropic WocSmqMJskKmaVJm --whatsapp iTC45nij8IDYCVtx --smtp y9rwalQb3LewU6k7 --openai CgrsEAzA3P6T323g`, y `--remitente` con el del nodo *Avisar por email* del agente de Mister Co. No generarlos dentro de `workflows/` del repo: ahí van sin credenciales.
- `publish:workflow` avisa que un n8n en marcha "aplica el cambio en breve"; igual se reinició el servicio al final para asegurarlo. Con todo seguido (importar la entrada, publicarla y reiniciar), el webhook de WhatsApp estuvo 33 segundos sin responder.
- Importar, publicar por CLI y reiniciar no toca la suscripción de Meta: al arrancar, n8n encuentra el webhook ya guardado en su base y no vuelve a consultar a Meta. Se comprobó el mismo día con un mensaje real al número de Mister Co.: entró por la entrada nueva, el agente contestó y quedaron los avisos de estado (`sent`, `delivered`) en `estados_mensaje`.

Los pasos, en este orden y con un respaldo previo:

1. En la base `agentes`, como superusuario: `CREATE ROLE portal_modulos LOGIN PASSWORD 'CLAVE'; GRANT CONNECT ON DATABASE agentes TO portal_modulos;`. Después, con el usuario `agentes`, volver a aplicar `deploy/agentes-schema.sql` (suma un índice en la tabla de mensajes; mientras lo crea, unos segundos, los agentes no pueden guardar mensajes: hacerlo en un momento tranquilo) y aplicar `deploy/modulos-schema.sql`.
2. En n8n, crear la credencial **OpenAI** con la clave de la cuenta (la usa el módulo Audios) y, en el `.env` del servidor, agregar `EXECUTIONS_DATA_PRUNE_HARD_DELETE_INTERVAL=5`.
3. Generar los workflows con las credenciales de producción: `python3 bin/generar-modulos.py --anthropic ID --whatsapp ID --smtp ID --remitente EMAIL --openai ID`.
4. Importar y **publicar en este orden**, porque n8n no publica un workflow si los que llama no están publicados: `SeguimBreve00001` y `TranscribirAud01`, `PrepararMensaj01`, `MotorModulos0001`, `AgenteComun00001`. Aparte, `EnviosProgram001` (seguimientos y recompra): mientras ninguna empresa tenga esos módulos, no manda nada.
5. `Consumo de IA`: importar la versión nueva y publicarla (antes, el paso 1, que agrega la columna `consumos.detalle`).
6. `Entrada WhatsApp`: export → `bin/parche-entrada-tabla.py` → importar → publicar. El parche no toca el disparador; verificar después la suscripción de Meta (ver más abajo).
7. Portal: `MODULOS_DB_USERNAME` y `MODULOS_DB_PASSWORD` en el `.env`, desplegar (corre tres migraciones) y, una vez, `php artisan storage:link`: las fotos del catálogo se sirven desde `/storage`. La primera vez que se abran los leads de cada agente, el portal vuelve a leer toda su historia (unos segundos); después solo lee lo nuevo.

### Qué se probó y cómo repetirlo

`pruebas/aceptacion.py` levanta tres empresas inventadas en un n8n aparte, con Meta, Claude, OpenAI y el correo simulados, y recorre:

- **A, sin módulos:** responde con el agente de siempre y no deja rastro en las tablas de módulos. (Que sea idéntica a antes de los módulos lo compara `linea_base.py` contra una grabación de `main`.)
- **B, mayorista con todos los módulos:** audio → precios del catálogo → datos → pedido → confirmación → vendedora de su país, con email y WhatsApp. Además: un reclamo, otra persona por turno, una de Argentina, el mismo pedido repetido, la clienta frecuente y quien no responde.
- **C, servicios:** sus propios datos, presupuestos sin catálogo, una sola vendedora y el seguimiento de minutos de siempre.
- **Separación:** con el rol del portal, cada empresa ve y escribe solo lo suyo. Apagar y encender un módulo cambia al agente sin publicar nada.
- **Carga:** 300 personas nuevas a B (2 por segundo, mucho más que un día real) mientras A sigue atendiendo; después, 100 vuelven con una consulta de catálogo.
- **Portal:** con esa misma base, `tests/Acceptance` del portal mueve los leads por lo que hizo el agente, entra como vendedora (solo sus leads), marca la venta y arma el tablero; y comprueba que C tiene sus etapas, sus datos y nada de B.

No reemplaza una prueba con WhatsApp, Claude y OpenAI reales: eso solo se puede hacer en producción, con una empresa de prueba.



Meta solo permite texto libre hacia un número que le escribió al agente en las últimas 24 horas, así que el aviso al WhatsApp del equipo se envía con una **plantilla aprobada**. El nodo **Avisar por WhatsApp** ya viene preparado para la plantilla `aviso_derivacion` (operación *Send Template*), pero desactivado.

1. En [WhatsApp Manager](https://business.facebook.com/wa/manage/message-templates/) de la cuenta del cliente, crear la plantilla:
   - Nombre: `aviso_derivacion` · Categoría: **Utilidad** · Idioma: Español.
   - Cuerpo (dos variables y mucho texto fijo; Meta rechaza plantillas con demasiadas variables):
     ```
     Hola, un cliente necesita que lo atienda una persona del equipo de NOMBRE DEL CLIENTE.

     Cliente: {{1}}
     Consulta: {{2}}

     Respondele lo antes posible por WhatsApp. Este aviso lo envía automáticamente el agente de atención.
     ```
   - Ejemplos: `{{1}}` = `Juan Pérez (+595 981 123 456)`, `{{2}}` = `Quiere un presupuesto para una tienda online`. Sin encabezado ni botones.
2. Cuando Meta la apruebe, en el nodo verificar que **Template** sea `aviso_derivacion|CODIGO` con el código de idioma exacto de la plantilla (por ejemplo `es` o `es_AR`), activar el nodo, guardar y publicar.

Los parámetros se limpian (sin saltos de línea ni espacios repetidos) porque Meta rechaza el envío si los tienen. Cada aviso es un mensaje de plantilla de utilidad y Meta lo cobra.

## 6. Modo administrador

Un número de WhatsApp dado de alta como administrador de un agente deja de ser un cliente para ese agente. Lo atiende un asistente interno (`workflows/administrador.json`, ID `AdminAgente00001`, generado con `bin/generar-administrador.py`), que lo trata por su nombre, no le ofrece servicios y no lo deriva. En producción lo tiene el agente de WhatsApp de Mister Co. desde el 2026-12-30.

**Qué puede pedir, escribiendo normalmente:**

- Cómo viene el agente hoy, ayer, en la semana o en el mes: personas que escribieron, respuestas, derivaciones, demora, créditos usados.
- Qué conversaciones siguen derivadas a una persona, buscar un contacto y ver los últimos mensajes de una conversación.
- Cuántos créditos de IA quedan en el mes.
- Pausar al agente con un contacto (por defecto 24 horas) o reactivarlo. Si el nombre coincide con más de un contacto, pregunta cuál.

**Probar al agente como cliente:** escribir `modo cliente` (solo eso) hace que el agente lo atienda como a cualquier persona; `modo admin` lo devuelve. En modo cliente sus mensajes sí quedan como los de un contacto, con todo lo que eso implica (lead en el portal, derivación, pausa).

**Qué no queda de lo que escribe como administrador:** ni contacto, ni mensajes en la memoria que lee el portal, ni eventos. Su conversación está en `administracion.memoria` y cada pedido a la herramienta, en `administracion.registro`. El uso de IA sí se anota en `consumos`, a nombre de ese teléfono y del agente al que le escribió, y descuenta créditos como cualquier otro.

**Alta y baja** (en la base `agentes`; el cambio rige en el mensaje siguiente):

```sql
SELECT administracion.alta('PHONE_NUMBER_ID', '5959XXXXXXXX', 'Nombre');
SELECT administracion.baja('PHONE_NUMBER_ID', '5959XXXXXXXX');
```

**Cómo está hecho:** `bin/parche-administrador.py` agrega al agente la consulta `administracion.consultar()` (nodo *Consultar administrador*). Si quien escribe es administrador, el mensaje va a *Atender administrador* y no pasa por el resto del agente; si no lo es, o si la consulta falla, sigue por *Seguir como cliente* exactamente como antes. En un agente sin módulos la consulta va después de *Datos del cliente*. En uno con módulos va primero, sobre el mensaje tal como llega de Meta, para que el mensaje de un administrador no pase por *Preparar mensaje*: no espera a que se junten mensajes, no toma el turno, no se transcribe y no queda anotado en los módulos. Los dos parches se pueden aplicar en cualquier orden: `bin/parche-modulos.py` vuelve a correr este cuando el agente ya lo tenía. Todo lo que el asistente puede hacer está en `administracion.ejecutar()` (`deploy/administrador-schema.sql`): una acción nueva se agrega ahí y en `HERRAMIENTA` de `bin/generar-administrador.py`. Meta firma cada aviso y n8n descarta los que no traen la firma, así que el número de quien escribe no se puede falsificar.

**Límites:** solo mensajes de texto (un audio suyo no se transcribe, aunque la empresa tenga el módulo Audios); las órdenes son pausar y reactivar. Lo demás (textos del agente, horarios, usuarios) se sigue cambiando en el editor o en el portal.

**Ponerlo en otro agente:**

1. Con el usuario `agentes`: `psql -h 127.0.0.1 -U agentes -d agentes -f deploy/administrador-schema.sql` (solo agrega).
2. En la Mac: `python3 bin/generar-administrador.py --anthropic ID --whatsapp ID --salida ARCHIVO.json`, con las credenciales del agente. Subir el archivo, importarlo y publicarlo (`AdminAgente00001`) antes que el agente, porque n8n no publica un workflow si los que llama no están publicados. Un solo workflow sirve para todos los agentes que usen esas credenciales.
3. Exportar el agente, aplicarle `bin/parche-administrador.py` en la Mac, importarlo y publicarlo. Con n8n detenido mientras se importa y se publica no se pierde ningún mensaje: Meta reintenta los avisos que no pudo entregar.
4. Dar de alta al administrador con `administracion.alta()`.

Prueba: `PRUEBAS_ID=11 python3 pruebas/administrador.py` para un agente sin módulos; con `--modulos`, para uno conectado al motor (primero sin módulos activos, que tiene que dar lo mismo, y después con Mensajes seguidos y Audios); con `--agente EXPORT.json`, sobre un export de producción.

En Mister Co. se puso el 2026-12-30 con n8n detenido 25 segundos. Respaldo previo en el servidor: `/root/respaldo-pre-administrador-20261230-1852/` (el agente como estaba y la base `agentes`).

## 7. Cómo funciona la derivación

1. Cuando corresponde derivar, el agente le avisa al cliente que lo va a contactar una persona y manda al equipo el email (y, si está activo, el WhatsApp) con el resumen y el enlace `wa.me` al cliente.
2. El agente queda en pausa para ese contacto durante `horas_pausa`. Si el cliente vuelve a escribir, recibe una sola vez `mensaje_pausa` y después silencio, para no superponerse con la persona del equipo.
3. La persona del equipo contacta al cliente desde su propio WhatsApp con el enlace del aviso. El número del agente está en la API de Meta y no se puede usar desde la app del teléfono.
4. Al vencer la pausa, el agente vuelve a atender a ese contacto y conserva la memoria de la conversación. Para reactivarlo antes: `DELETE FROM pausas WHERE telefono = '...'` en la base `agentes`.

## Importante: no probar los disparadores publicados

Con una entrada (o un agente con WhatsApp Trigger propio) publicada, **no usar "Execute step" ni "Execute workflow" sobre sus disparadores**. Con la app común, un error ahí deja sordos a todos los clientes. Meta admite un solo webhook por app: la prueba intenta cambiarlo por la URL de prueba, falla, y al limpiar puede borrar la suscripción del agente. Desde ese momento Meta deja de enviar mensajes y el agente no responde (pasó el 2026-11-20). Para revisar qué recibió el agente, usar la pestaña **Executions** o el portal (agent.codexpy.com).

Si pasa: despublicar y volver a publicar el workflow (n8n crea la suscripción al publicar; reiniciar n8n no alcanza). Para verificar la suscripción: `GET https://graph.facebook.com/v19.0/{APP_ID}/subscriptions` con el token de app `APP_ID|APP_SECRET`; tiene que haber un `whatsapp_business_account` apuntando a la URL `/webhook/.../webhook` del agente.

## 8. Pendientes conocidos de la plantilla

- **Mensajes que no son texto:** audios, imágenes y documentos reciben un mensaje fijo.

Del diagnóstico externo del 2026-11-25, antes de sumar el segundo cliente:

- Eventos `mensaje_recibido` y `error` en la tabla `eventos` (hoy el portal no cuenta los mensajes en pausa, los que no son texto ni los que fallaron).
- Alerta programada desde el portal: agente sin actividad o con avisos fallidos.
- Acceso SSH con clave en lugar de contraseña (`.env.deploy` y `.deploy.env` del portal).
- Retención automática de conversaciones y cláusula contractual sobre los datos.

Al escalar:

- Limitar el gasto por contacto. (La lógica común y el agrupado de mensajes seguidos ya están, para las empresas con módulos: punto 5 ter.)
- Personas sin teléfono visible en los agentes sin módulos: Meta manda un ID en lugar del número y el nodo de WhatsApp no puede responderles.
- Consolidación diaria de estadísticas para el portal.
- Imágenes, audios en los agentes sin módulos (con el módulo Audios ya se transcriben: punto 5 ter) y la migración a Docker que anuncia n8n.
