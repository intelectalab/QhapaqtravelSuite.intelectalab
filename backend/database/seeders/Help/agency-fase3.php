<?php

$article = fn (string $slug, string $module, string $screen, string $title, string $summary, array $steps, array $faqs, array $keywords): array => [
    'slug' => $slug,
    'audience' => 'agency',
    'module' => $module,
    'screen' => $screen,
    'title' => $title,
    'summary' => $summary,
    'steps' => array_map(fn (array $step): array => ['title' => $step[0], 'text' => $step[1]], $steps),
    'faqs' => array_map(fn (array $faq): array => ['question' => $faq[0], 'answer' => $faq[1]], $faqs),
    'keywords' => $keywords,
    'roles' => [],
];

return [
    $article('crm-metas-equipos', 'Clientes y consultas', '/crm/metas/equipos', 'Equipos de ventas y política de bonos', 'Arma los equipos de ventas que comparten metas y define cómo se calcula el bono cuando se cumplen.', [
        ['Crear un equipo', 'Pulsa «Nuevo equipo», ponle nombre y elige a sus integrantes y a su líder.'],
        ['Política de bonos', 'En «Política de bonos» define desde qué porcentaje de cumplimiento se paga y cuánto. Guardarla pide permiso de configuración.'],
    ], [
        ['¿Puedo quitar un equipo?', 'Solo si no tiene metas asignadas. Si las tiene, primero reasígnalas.'],
    ], ['metas', 'equipos', 'bonos', 'ranking']),
    $article('crm-cuentas-corporativas', 'Clientes y consultas', '/crm/cuentas-corporativas', 'Cuentas corporativas', 'Gestiona a las empresas que compran viajes a crédito: condiciones, centros de costo, viajeros y quiénes usan su panel en el portal.', [
        ['Dar de alta una cuenta', 'Elige el cliente empresa, los días de crédito y si exige aprobación desde un monto.'],
        ['Centros de costo y viajeros', 'En sus pestañas registra los centros de costo con su presupuesto y los viajeros, uno por uno o desde un archivo CSV o Excel.'],
        ['Usuarios del panel', 'Invita a las personas de la empresa con su rol: administrador, aprobador, pagador o viajero.'],
    ], [
        ['¿Qué ve la empresa en el portal?', 'Sus compras, movimientos, estados de cuenta y aprobaciones, según el rol de cada usuario. Nunca ve costos ni márgenes.'],
        ['¿Puedo suspender una cuenta?', 'Sí. Mientras esté suspendida, el panel corporativo desaparece del portal de esa empresa.'],
    ], ['corporativo', 'empresa', 'centro de costo', 'aprobacion', 'credito']),
    $article('catalogo-importar', 'Catálogo', '/catalogo/importar', 'Importar productos', 'Carga tours desde una página web, un CSV, un PDF o un Excel. El sistema propone los productos y tú los revisas antes de crearlos.', [
        ['Subir el origen', 'Pega la dirección de la página o sube el archivo y pulsa «Analizar». La lectura corre en segundo plano: la fila muestra «En cola» o «Procesando» y se actualiza sola cuando termina. La columna Fuente muestra el nombre original de tu archivo.'],
        ['Revisar y confirmar', 'Revisa cada producto propuesto, corrige lo necesario y confirma. El destino siempre es una ciudad o destino de tu catálogo: si la fuente nombra un atractivo, como el Cañón del Colca, el producto queda en su ciudad (Arequipa) y el atractivo se muestra aparte. Se crean en borrador con la marca «Detectado por IA».'],
    ], [
        ['¿Se publican solos?', 'No. Quedan en borrador hasta que completes la ficha y los actives.'],
        ['¿De dónde sale la confianza?', 'De lo que la fuente deja claro de cada producto: nombre (30 %), destino de tu catálogo (20 %), duración escrita (15 %), precio (25 %) y moneda escrita (10 %). El icono junto al porcentaje dice qué faltó.'],
    ], ['importar', 'catalogo', 'csv', 'excel', 'ia', 'confianza', 'destino']),
    $article('catalogo-precios-dinamicos', 'Catálogo', '/catalogo/precios-dinamicos', 'Precios dinámicos', 'Reglas que suben o bajan el precio según la ocupación, la anticipación o el día, siempre dentro de un piso y un techo.', [
        ['Crear una regla', 'Elige el producto o la categoría, la condición, el ajuste y su prioridad.'],
        ['Simular', 'Antes de activarla, usa el simulador para ver el precio resultante en una fecha y con una ocupación dadas.'],
    ], [
        ['¿Pueden dejar un precio por debajo del costo?', 'No. Cada regla respeta el piso y el techo que defines.'],
        ['¿Dónde se aplican?', 'Las reglas del canal «Venta interna» ajustan el precio de la tarifa en el cotizador y en la reserva directa de los canales Directo y Corporativo; las de «Agencias B2B», el neto que ve cada agencia en su portal y la reserva directa del canal B2B; las de «Sitio web», la reserva directa del canal E-commerce. Cotizaciones y reservas guardan el ajuste usado, así que cambiar o apagar una regla no altera lo ya vendido.'],
    ], ['precio', 'dinamico', 'ocupacion', 'simulador']),
    $article('asistente-ia', 'General', '/asistente', 'Asistente con IA', 'Pide al asistente borradores de cotizaciones, respuestas o resúmenes. Nada se aplica sin que lo revises.', [
        ['Hacer un pedido', 'Escribe qué necesitas y elige sobre qué registro trabajar. El borrador se prepara en segundo plano: la tarjeta dice «Procesando» y se completa sola, normalmente en menos de un minuto, mientras sigues trabajando.'],
        ['Desde la cotización, la consulta o la bandeja', 'Pulsa «Asistente» en la ficha de la cotización, en la de la consulta o en la conversación de la bandeja. El panel lateral ya trae los datos del registro (nombre del cliente, pasajeros, fechas, destinos, servicios o los últimos mensajes) y te propone un pedido que puedes cambiar. Correos, teléfonos y notas internas no se envían.'],
        ['Responder en la bandeja', 'En una conversación, «Responder» pega el borrador en la caja de respuesta. Revísalo y envíalo tú: el asistente nunca envía solo.'],
        ['Aplicar o descartar', 'Revisa el borrador y aplícalo o descártalo. Los datos sensibles del cliente no se envían al asistente.'],
        ['Si se acaba el cupo', 'Al agotar los pedidos del mes, el cupo se renueva el 1 del mes siguiente. Si la plataforma ofrece un paquete extra para tu plan, quien administra la suscripción lo compra desde el aviso del asistente y vale para ese mes.'],
        ['Aplicar a una cotización ya enviada', 'Si la cotización está en borrador, el texto se agrega a la versión vigente. Si ya la enviaste, aplicar crea una versión nueva en borrador y pide confirmar: el cliente sigue viendo la versión anterior hasta que envíes la nueva. Si el cliente ya la aprobó o hay una aprobación interna pendiente, el aviso sale en rojo y pide un segundo clic porque esa aprobación se anula. Una cotización convertida en reserva no cambia.'],
        ['Armar la cotización desde el itinerario', 'En un itinerario o un borrador de cotización que no salió de una cotización, pulsa «Armar cotización». Elige el cliente, la fecha de inicio, los pasajeros y la moneda. «Ver montos» calcula el total y el margen con las tarifas vigentes; «Crear cotización» la crea en borrador y te lleva a ella para revisarla y enviarla. Cada servicio del itinerario cae en su día. Los que no tienen tarifa para esa fecha quedan fuera y anotados en las notas de la cotización.'],
    ], [
        ['¿Tiene límite?', 'Sí, un cupo mensual según tu plan. Lo ves en la misma pantalla.'],
        ['¿El asistente pone los precios?', 'No. El asistente solo elige y ordena los servicios del catálogo. Los montos, el IGV y el margen los calcula el motor de tarifas de la cotización, igual que si la armaras a mano con los mismos servicios y fechas.'],
    ], ['ia', 'asistente', 'borrador', 'cupo', 'panel', 'bandeja', 'responder', 'armar cotización', 'itinerario']),
    $article('marketing-recuperacion', 'Marketing', '/marketing/recuperacion', 'Recuperación de ventas', 'Flujos que escriben al cliente que dejó un carrito o una cotización sin cerrar, para retomar la venta.', [
        ['Crear un flujo', 'Elige qué se recupera, cuánto esperar y qué mensaje enviar.'],
        ['Cómo sale', 'Cada 15 minutos el sistema busca carritos sin actividad y cotizaciones enviadas sin respuesta que ya cumplieron la espera, y escribe al cliente. Entre un intento y el siguiente deja la misma espera, hasta el máximo de intentos del flujo.'],
        ['Ver los intentos', 'En «Intentos» revisa a quién se escribió, cuándo y si volvió a comprar. Si el cliente compra después del mensaje, el intento queda «Recuperado» con la reserva y su importe.'],
        ['Leer el embudo', 'En «Embudo» ves carritos y cotizaciones abandonados, cuántos tenían datos de contacto, a cuántos se escribió, cuántos abrieron o hicieron clic y cuántos se recuperaron, con el ingreso en soles. Cada porcentaje se mide sobre la etapa anterior de su propio embudo: los carritos contactados sobre los carritos identificados y las cotizaciones contactadas sobre las cotizaciones identificadas. Cada flujo muestra además el resultado de cada intento.'],
    ], [
        ['¿Cuándo un carrito cuenta como abandonado?', 'Cuando tiene productos y se marcó como abandonado o vencido, o sigue activo sin cambios más de 60 minutos. Ese tiempo se cambia en Campañas › Medición.'],
        ['¿Se escribe a quien no dio permiso?', 'No. Solo a quien aceptó recibir comunicaciones por ese canal; si no, el intento queda «Descartado».'],
        ['¿Qué enlace recibe el cliente?', 'En una cotización, el enlace de su propuesta para revisarla y aprobarla; en un carrito, el carrito del sitio de la agencia.'],
    ], ['recuperacion', 'carrito', 'abandono', 'marketing']),
    $article('canales-ota', 'Canales', '/canales/ota', 'Conexión con OTAs', 'Conecta tu catálogo con Viator, GetYourGuide y Civitatis por su API de proveedor: la OTA consulta tu disponibilidad real, reserva al momento y cada venta en cualquier canal le baja el cupo.', [
        ['Conectar', 'Pulsa «Conectar OTA» y elige la OTA. Viator pide tu clave de operador; GetYourGuide usa la cuenta de la plataforma; Civitatis recibe un token que se muestra una sola vez para que se lo entregues. Si una OTA dice «Sin configurar», la plataforma aún no la activa.'],
        ['Registrar la conexión en la OTA', 'En la tarjeta de la conexión pulsa «Cómo conectar»: verás la dirección que registras en la extranet de la OTA y los pasos de cada una.'],
        ['Relacionar productos', 'En «Mapeos» indica qué producto tuyo corresponde a cada uno de la OTA. Puedes fijar un cupo máximo por salida o cerrar la venta solo en esa OTA.'],
        ['Reservas recibidas', 'La OTA reserva al momento si hay cupo. Si la conexión tiene un cliente por defecto, se crea sola la reserva confirmada con sus pasajeros y su canal de origen; si no, queda «Recibida» y pulsas «Convertir».'],
        ['Cancelar en la OTA', 'Si cancelas en el sistema una reserva que vino de una OTA, el cupo se libera y la reserva aparece en «Cancelar en la OTA». Ninguna de estas OTAs permite cancelar por API: cancélala en su extranet y pulsa «Ya la cancelé».'],
    ], [
        ['¿Cómo se entera la OTA de una venta en otro canal?', 'Al confirmar, cancelar o reprogramar cualquier reserva se publica la disponibilidad nueva en las OTAs conectadas, y cada 30 minutos se republica todo por si algo cambió sin una venta, como un bloqueo.'],
        ['¿Qué pasa si un producto no está relacionado?', 'La reserva que llega se rechaza y queda registrada para que la revises.'],
        ['¿Por cuánto se registra la reserva?', 'Por el neto que te paga la OTA: la venta menos su comisión. Los tres montos se ven al convertirla y quedan en la reserva.'],
        ['¿Y si ya no hay cupo?', 'La OTA recibe «sin disponibilidad» y no se crea nada. Si la OTA la cancela después de confirmada, la reserva se cancela con su política.'],
        ['¿Perdí el token de Civitatis?', 'Pulsa «Nuevo token» en la conexión. El anterior deja de funcionar al instante; entrégale el nuevo a Civitatis.'],
    ], ['ota', 'canal', 'mapeo', 'reservas externas', 'convertir', 'viator', 'getyourguide', 'civitatis', 'cupo', 'disponibilidad']),
    $article('canales-marketplace', 'Canales', '/canales/marketplace', 'Mercado entre agencias', 'Publica tus tours para que otros operadores los revendan y vende los de tus aliados, con comisión acordada.', [
        ['Publicar', 'En «Mis publicaciones» elige qué productos ofreces y con qué comisión.'],
        ['Alianzas', 'Acepta o rechaza las solicitudes de otros operadores.'],
        ['Vender', 'En «Red de operadores», con la alianza activa, pulsa «Vender», elige a tu cliente, la fecha y los pasajeros.'],
        ['Entrar al mercado entre agencias', 'Activa «Mercado entre agencias» en Configuración › Canales. Mientras esté apagado no puedes publicar, pedir alianzas ni vender, y al apagarlo se pausan tus publicaciones. En Configuración › Catálogo eliges la comisión sugerida al publicar y los días de crédito que das a tus aliados.'],
        ['Publicar', 'En «Mis publicaciones» elige qué productos ofreces y con qué comisión.'],
        ['Alianzas', 'Acepta o rechaza las solicitudes de otros operadores. Cada alianza guarda su comisión, la forma de pago (prepago o crédito) y la tarifa de plataforma vigente al pedirla.'],
        ['Vender', 'En «Red de operadores», con la alianza activa, pulsa «Vender», elige a tu cliente, la fecha y los pasajeros.'],
        ['Ventas y liquidaciones', 'En «Ventas y liquidaciones» ves cada venta entre aliados con su estado y el código de tu reserva. Con «Liquidaciones» ves el cierre de cada periodo con lo que te deben o debes y cuánto ya se pagó.'],
    ], [
        ['¿Cuándo queda confirmada una venta del mercado entre agencias?', 'Al momento, si el operador tiene cupo para esa fecha. Se crea su reserva con tu agencia como cliente y, en tu agencia, la reserva de tu cliente al precio que le vendiste.'],
        ['¿Qué pasa si no hay cupo?', 'La venta queda rechazada y no se crea ninguna reserva. Prueba con otra fecha o menos pasajeros.'],
        ['¿Cuánto cobra el operador?', 'El monto de la venta menos tu comisión. Ese neto queda como costo en tu reserva y como cobro en la del operador.'],
        ['¿Dónde veo lo que nos debemos entre agencias?', 'En Finanzas. El operador tiene una cuenta por cobrar por cada venta, con tu agencia como cliente. Tu agencia tiene la cuenta por pagar al operador, que se registra como proveedor con su RUC. Las dos vencen el mismo día: con prepago, 7 días antes del viaje; con crédito, el día del viaje más los días de crédito del operador. Cada agencia registra su pago o su cobro como cualquier otro.'],
        ['¿Qué es la liquidación?', 'Al cerrar cada periodo (mensual, salvo que la plataforma indique otro) se agrupan las ventas confirmadas de cada alianza, pasan a «Liquidada» y ambas agencias reciben un correo con el total. La tarifa de plataforma (1 % por defecto) la paga el operador y se factura en su suscripción.'],
    ], ['marketplace', 'b2b', 'aliados', 'comision', 'liquidacion', 'cuenta por pagar']),
    $article('admin-whatsapp', 'Administración', '/admin/whatsapp', 'WhatsApp de la agencia', 'Configura el número de WhatsApp y las plantillas de mensaje que se usan para escribir a los clientes.', [
        ['Número', 'Registra el número de la agencia. Mientras no se conecte el proveedor, funciona en modo de prueba.'],
        ['Plantillas', 'Crea las plantillas y envíalas a revisión. Solo las aprobadas se pueden usar.'],
        ['Avisos del equipo', 'Pulsa «Avisos del equipo» para agregar en borrador las plantillas de los avisos a guías, conductores y gerencia: servicio asignado, reasignado o liberado e incidencia crítica. Al conectar el número se agregan solas. Revisa el texto y envíalas a Meta con el botón de enviar de cada fila.'],
        ['Fotos, audios y documentos', 'En Mensajes puedes adjuntar fotos y documentos a una respuesta de WhatsApp. Lo que envía el cliente se descarga, pasa por el antivirus y se guarda cifrado en la conversación; si un archivo no pasa la revisión, queda una nota y no se guarda.'],
    ], [
        ['¿Puedo escribir a cualquier cliente?', 'Solo con una plantilla aprobada y si el cliente aceptó recibir mensajes.'],
        ['¿Por qué un aviso al guía figura como no enviado?', 'Pasaron más de 24 horas desde el último mensaje de esa persona y la plantilla del aviso aún no está aprobada por Meta. El motivo queda en el aviso; envía la plantilla a revisión para que la próxima vez salga.'],
    ], ['whatsapp', 'plantilla', 'mensajes', 'avisos al equipo', 'adjuntos']),
    $article('operaciones-checkin', 'Operaciones', '/operaciones/checkin', 'Check-in con QR', 'Registra la llegada de cada pasajero leyendo el código QR de su pase, y gestiona los deslindes que deben firmar.', [
        ['Servicios del día', 'Elige el servicio y abre su manifiesto.'],
        ['Escanear', 'Lee el QR del pase. Cada pase sirve una sola vez y solo el día del servicio.'],
        ['Desde la app del operador', 'Con el servicio en curso, toca «Escanear pase QR» y apunta la cámara al pase del pasajero. Su ingreso queda marcado en la lista de pasajeros. Cada vez que la app sincroniza guarda los pases de tus servicios del día; sin señal valida el QR con esos pases, avisa si ya se usó, es de otro servicio o falta el deslinde, y envía el ingreso a la agencia al volver la conexión. Si dos teléfonos registran el mismo pase, se conserva la hora más temprana. La agencia puede apagarlo en Configuración › Operaciones › «Escáner QR sin conexión».'],
        ['Deslindes', 'En «Deslindes» mantén las plantillas que el pasajero firma desde su portal.'],
    ], [
        ['¿Quién puede escanear?', 'El guía o el conductor asignado al servicio.'],
        ['¿Qué pasa si el pase es de otro servicio?', 'La app avisa que no pertenece al servicio que estás registrando y el pase sigue sin usar.'],
        ['¿Y si falta la firma del deslinde?', 'Si el servicio exige deslinde, el pasajero no puede ingresar sin firmarlo.'],
    ], ['check-in', 'qr', 'manifiesto', 'deslinde']),
    $article('finanzas-estados-cuenta-corporativos', 'Finanzas', '/finanzas/estados-cuenta-corporativos', 'Estados de cuenta corporativos', 'Genera, envía y anula los estados de cuenta mensuales de las empresas con crédito.', [
        ['Generar', 'Elige la cuenta y el mes. El sistema arma el saldo inicial, compras, pagos, notas de crédito y saldo final.'],
        ['Enviar o descargar', 'Envíalo por correo a los destinatarios de la empresa o descarga el PDF.'],
    ], [
        ['¿Puedo generar dos veces el mismo mes?', 'No. Si necesitas corregirlo, anúlalo y vuelve a generarlo.'],
    ], ['estado de cuenta', 'corporativo', 'credito', 'pdf']),
    $article('finanzas-links-de-pago', 'Finanzas', '/finanzas/links-de-pago', 'Links de pago', 'Crea un enlace seguro para que el cliente pague una cuota o una reserva en línea.', [
        ['Crear', 'Elige la cuota o la reserva, el monto y la vigencia.'],
        ['Enviar', 'Envíalo por correo o WhatsApp, o copia el enlace.'],
        ['Seguimiento', 'Cuando el cliente paga, el cobro se registra y se aplica solo.'],
        ['Yape en el link', 'Si tu pasarela es Culqi o Mercado Pago y el link es en soles, el cliente paga con Yape dentro del link: escribe su celular y el código de aprobación que genera en su app, y el pago se confirma al instante.'],
    ], [
        ['¿Puedo cancelar un link?', 'Sí, mientras no esté pagado.'],
        ['¿Y Plin o PagoEfectivo?', 'Ninguna pasarela conectada cobra Plin directo, así que siguen el flujo de la pasarela y el link se confirma cuando ella avisa. PagoEfectivo por Izipay se activará cuando se valide con la cuenta de la agencia.'],
    ], ['link de pago', 'cobro', 'pago en linea', 'yape', 'plin', 'pagoefectivo']),
    $article('finanzas-vales', 'Finanzas', '/finanzas/vales', 'Vales de regalo', 'Vende y administra vales de regalo que el cliente usa para pagar sus viajes.', [
        ['Emitir', 'Crea el vale con su monto y vigencia. El código se muestra una sola vez. Si eliges «Enviar el», el correo con el código sale ese día a las 8:00; mientras tanto el código queda guardado cifrado.'],
        ['Canjear o anular', 'Desde el detalle registra un canje o anula el vale.'],
    ], [
        ['¿Se pueden comprar en el sitio?', 'Sí, en la página de regalos del sitio, pagando con tarjeta.'],
    ], ['vale', 'gift card', 'regalo', 'canje']),
    $article('finanzas-exportacion-contable', 'Finanzas', '/finanzas/exportacion-contable', 'Exportación contable', 'Genera el archivo para tu sistema contable con las ventas, cobros y pagos del periodo.', [
        ['Plan de cuentas', 'En «Plan de cuentas» relaciona cada concepto con su cuenta contable.'],
        ['Exportar', 'Elige el sistema de destino y el periodo, y descarga el archivo.'],
    ], [
        ['¿Por qué no me deja exportar?', 'Falta relacionar alguna cuenta. El aviso dice cuál.'],
    ], ['contabilidad', 'exportar', 'plan de cuentas']),
    $article('canales-vitrina', 'Canales', '/canales/vitrina', 'Vitrina Rutas Libres', 'Publica tus free tours en la vitrina de la plataforma y recibe reservas con nombre y correo.', [
        ['Publicar', 'En «Publicaciones» crea la publicación con horarios y punto de encuentro.'],
        ['Reservas y asistencia', 'En «Reservas» marca quién asistió. El día anterior a cada salida, a las 18:00, el viajero recibe un correo con la hora, el punto de encuentro y el enlace para cancelar.'],
        ['Cargos', 'En «Cargos y comisiones» ves por mes los cargos por asistente que superan las reservas gratuitas y las comisiones de tus tours de pago.'],
        ['Factura del mes', 'El día 1 {producto} factura los cargos del mes anterior a tu suscripción. La columna «Factura» muestra el número y si está por pagar o pagada; el mes en curso aún no se factura.'],
    ], [
        ['¿Tiene costo?', 'Hay un número de reservas gratuitas al mes; las siguientes se cobran según tu plan.'],
        ['¿Qué pasa si marco no-show después de la factura?', 'El cargo ya facturado se mantiene. Marca la asistencia antes de fin de mes para que un no-show no se cobre.'],
    ], ['vitrina', 'free tour', 'rutas libres', 'factura', 'comisión']),
    $article('canales-seo', 'Canales', '/canales/seo', 'Dominio y buscadores', 'Tu sitio funciona en tu subdominio de {producto} y, si quieres, también en tu propio dominio con certificado; además mejora cómo aparece en Google.', [
        ['Tu subdominio', 'La primera tarjeta muestra tu subdominio incluido. Siempre está activo y con certificado, aunque agregues un dominio propio.'],
        ['Dominio propio', 'Pulsa «Agregar dominio», escribe el dominio y elige su uso (sitio principal, reservas, blog o aventuras). Cada registro muestra su tipo, nombre y valor: haz clic en cada uno para copiarlo y créalo en tu proveedor de dominio. El TXT prueba que el dominio es tuyo; el CNAME (o A si es un dominio raíz) hace que muestre tu sitio.'],
        ['Verificación y certificado', 'Revisamos el DNS cada 10 minutos durante 72 horas y la pantalla se actualiza sola. Si ya creaste los registros, pulsa «Revisar ahora». Al verificarse emitimos el certificado, que se renueva solo 30 días antes de vencer. Si el certificado falla, el motivo aparece en la tarjeta y puedes pulsar «Reintentar certificado».'],
        ['Retirar', '«Retirar» deja de mostrar tu sitio en ese dominio y lo libera; tu subdominio sigue funcionando.'],
        ['Auditoría y redirecciones', 'Revisa la auditoría de cada página y crea redirecciones cuando cambies una dirección.'],
    ], [
        ['¿Cuánto tarda en verificarse?', 'Depende de tu proveedor de dominio: a veces minutos, a veces horas. Pasadas 72 horas sin los registros, el dominio queda en error y puedes revisarlo a mano cuando los corrijas.'],
        ['¿Por qué no puedo agregar un dominio de {producto}?', 'Porque los dominios de la plataforma no se registran como dominio propio: tu subdominio ya está activo.'],
        ['¿Por qué rechaza una redirección?', 'Porque formaría una cadena de redirecciones. Apunta directo a la dirección final.'],
    ], ['dominio', 'subdominio', 'ssl', 'certificado', 'dns', 'cname', 'txt', 'seo', 'redireccion', 'sitemap']),
    $article('canales-seguimiento', 'Canales', '/canales/seguimiento', 'Seguimiento y píxeles', 'Conecta Google Analytics, Meta y otros proveedores para medir tus campañas, respetando el consentimiento de cookies.', [
        ['Agregar una etiqueta', 'Elige el proveedor y escribe su identificador. Las estándar se activan al guardar.'],
        ['Conversiones', 'Indica qué eventos se envían a cada proveedor: compra, pedido de viaje, contacto.'],
        ['Scripts propios', 'Un script propio pasa por revisión antes de cargarse en el sitio.'],
    ], [
        ['¿Se cargan sin permiso del visitante?', 'No. Las de marketing esperan el consentimiento, y en el pago no se carga ninguna.'],
        ['¿Cuánto tarda en verse un cambio?', 'Menos de un minuto. Crear, editar, pausar o borrar una etiqueta queda en la auditoría con cómo estaba antes y después.'],
        ['¿Qué proveedores tengo en mi plan?', 'Starter usa Google Analytics 4, Google Tag Manager y Meta Pixel desde el navegador. Google Ads, TikTok, LinkedIn, Clarity, scripts propios y el envío desde el servidor piden Professional, Enterprise o el complemento Marketing Pro (S/ 39 al mes + IGV, en Suscripción y uso).'],
    ], ['pixel', 'analytics', 'meta', 'conversiones', 'cookies', 'marketing pro']),
    $article('canales-aventuras', 'Canales', '/canales/aventuras', 'Blog de aventuras', 'Publica historias de tus viajeros en el sitio, con su consentimiento.', [
        ['Escribir una historia', 'Crea la historia con fotos y el tour relacionado.'],
        ['Pedir consentimiento', 'Envíala al cliente para que la apruebe desde su portal.'],
        ['Publicar', 'Con el consentimiento, publícala. Aparece en la sección «Aventuras de viajeros» del sitio.'],
    ], [
        ['¿Qué pasa si el cliente retira el permiso?', 'La historia se despublica en el momento.'],
    ], ['aventuras', 'historias', 'blog', 'consentimiento']),
    $article('finanzas-pasarelas', 'Finanzas', '/finanzas/pasarelas', 'Pasarelas y comisiones', 'Conecta tu cuenta de Izipay, Culqi, Niubiz o Mercado Pago para cobrar con tarjeta, y revisa cuánto cobra cada pasarela por transacción.', [
        ['Conectar', '«Conectar pasarela», elige Izipay, Culqi, Niubiz o Mercado Pago y escribe las credenciales que te dio la pasarela. Empieza en modo Pruebas con las credenciales de prueba; cuando todo funcione, cambia a Producción con las de producción. Se guardan cifradas y no se vuelven a mostrar.'],
        ['Probar la conexión', 'Al guardar las credenciales probamos la conexión. Puedes repetirla con «Probar conexión»: si falla, la tarjeta dice por qué, por ejemplo una llave de otro modo.'],
        ['Avisos de la pasarela', 'Copia la «URL de notificaciones» de la tarjeta y pégala en el panel de tu pasarela (en Mercado Pago copia también la clave secreta que te da). Así confirmamos los pagos aunque el cliente cierre el navegador. Niubiz no la necesita.'],
        ['Activar', 'Deja la cuenta en estado Activa. Desde ese momento, las tarjetas del sitio, los links de pago, el portal del cliente, los vales de regalo y la venta en ruta se cobran por esa cuenta.'],
        ['Comisiones', 'Revisa la comisión de cada cobro e importa la liquidación de la pasarela.'],
        ['Trasladar la comisión', 'En «Configurar», activa «Trasladar la comisión al cliente como recargo». Quien paga con tarjeta en el sitio, un link de pago o el portal ve el recargo y el total antes de pagar. Queda como un cargo aparte de la reserva y no baja la deuda de la cuota. Yape, Plin, las transferencias y los vales de regalo no lo llevan. Antes de activarlo, revisa tu contrato con la pasarela y la norma del consumidor.'],
    ], [
        ['¿Qué credenciales pide cada pasarela?', 'Izipay: usuario (ID de tienda), contraseña, clave pública JavaScript y clave HMAC-SHA-256. Culqi: llave pública y llave secreta. Niubiz: código de comercio, usuario y contraseña de la API. Mercado Pago: Public Key, Access Token y la clave secreta de webhooks.'],
        ['¿Los datos de la tarjeta pasan por {producto}?', 'No. El cliente los escribe en el formulario seguro de la pasarela y a nosotros solo nos llega una referencia del cobro y los últimos 4 dígitos.'],
        ['¿Se nota el modo Pruebas en el sitio?', 'Sí. El formulario de pago avisa que la pasarela está en modo prueba y que no se cobra dinero real.'],
        ['¿Puedo comparar pasarelas?', 'Sí, el simulador muestra cuánto recibirías con cada una.'],
    ], ['pasarela', 'comision', 'izipay', 'culqi', 'niubiz', 'mercado pago', 'tarjeta', 'credenciales', 'webhook', 'paypal', 'yape', 'liquidacion']),
    $article('reportes-alertas', 'Inteligencia', '/reportes/alertas', 'Alertas de rentabilidad', 'Avisos diarios sobre cobranza, márgenes, proveedores, metas y demanda, para actuar a tiempo.', [
        ['Revisar', 'Cada alerta indica el registro, por qué apareció y una acción sugerida. El título lleva a la cotización, el servicio, la meta o el producto.'],
        ['Filtrar', 'Elige un tipo: cobranza atrasada, margen bajo, proveedor caro, meta en riesgo o demanda alta.'],
        ['Resolver', 'Cuando la atiendas, márcala como resuelta, o descártala si no aplica. No vuelve a aparecer en 30 días.'],
    ], [
        ['¿Cuándo sale cada alerta?', 'Cobranza atrasada: cuotas vencidas con saldo. Margen bajo: cotizaciones abiertas bajo el margen mínimo de Configuración › Políticas. Proveedor caro: un servicio que cuesta más de 15 % sobre el de otro proveedor del mismo tipo, unidad, moneda y ciudad (en hoteles, también con las mismas estrellas). Meta en riesgo: una meta vigente que, sumando las oportunidades que cierran en el periodo, no proyecta llegar al 100 %. Demanda alta: salidas de los próximos 60 días con 85 % de cupos vendidos o más, y productos cotizados 5 veces o más en 7 días.'],
        ['¿Qué la hace de severidad alta?', 'Cobranza con más de 15 días o un saldo de más de 3 000 en su moneda, márgenes bajo el 5 %, servicios 40 % más caros que la alternativa, metas que proyectan menos del 80 % y salidas agotadas.'],
        ['¿Todos ven las alertas de margen y de proveedores?', 'No. Solo quien puede ver la rentabilidad.'],
    ], ['alertas', 'rentabilidad', 'margen', 'cobranza', 'proveedor', 'meta', 'demanda']),
    $article('reportes-visitas', 'Inteligencia', '/reportes/visitas', 'Visitas del sitio', 'Cuántas personas visitan tu sitio, qué páginas ven, de dónde llegan y desde qué dispositivo. Se mide sin cookies.', [
        ['Elegir el periodo', 'Cambia entre 7, 30 y 90 días.'],
        ['Explorar', 'Revisa la tendencia, las visitas en vivo, las páginas, las fuentes, los dispositivos y los países.'],
        ['Exportar', 'Descarga los datos en CSV desde Professional o con Marketing Pro.'],
    ], [
        ['¿Coincide con Google Analytics?', 'No exactamente: aquí se cuenta sin cookies, así que suele mostrar algo más de visitas.'],
        ['¿Cada cuánto se actualizan las cifras?', 'Cada hora para el día de hoy, y a las 03:00 se cierra el día anterior. Las visitas en vivo muestran los últimos 30 minutos al instante.'],
        ['¿Cuánto historial veo?', 'En Starter, los últimos 30 días sin exportación. En Professional, Enterprise o con Marketing Pro, 13 meses con exportación en CSV.'],
    ], ['visitas', 'analitica', 'trafico', 'paginas', 'marketing pro']),
    $article('finanzas-liquidaciones-ota', 'Finanzas', '/finanzas/liquidaciones-ota', 'Liquidaciones de OTAs', 'Importa el archivo de pago de cada OTA: cada línea se cruza sola con su reserva y solo quedan por resolver las diferencias reales.', [
        ['Importar', 'Pulsa «Importar liquidación», elige la conexión y sube el archivo que descargas de la extranet de la OTA en CSV, TXT o XLSX. Se reconocen la referencia de la reserva y el neto, o el bruto y la comisión.'],
        ['Cruce automático', 'Cada línea se compara con el neto esperado de su reserva (venta menos comisión) con la tolerancia de la conexión. También aparecen las reservas confirmadas del periodo que la OTA no pagó.'],
        ['Resolver una diferencia', 'En «Diferencias por resolver» pulsa «Resolver», elige si aceptas el monto de la OTA, si acordaste un ajuste o si la línea no corresponde, y escribe el motivo. Queda en la auditoría.'],
        ['Volver a cruzar', 'Si una reserva llegó después del archivo, abre la liquidación y pulsa «Volver a cruzar». Las diferencias cerradas por una persona se conservan.'],
    ], [
        ['¿Qué motivos de diferencia hay?', 'Monto distinto, comisión distinta, moneda distinta, reserva no encontrada, reserva cancelada, línea repetida y reserva no liquidada.'],
        ['¿Qué pasa con una reserva que la OTA no pagó?', 'Queda como «No liquidada». Si la OTA la paga en una liquidación posterior, se cierra sola indicando en cuál.'],
        ['¿Dónde cambio la tolerancia?', 'En Canales › OTAs, al editar la conexión: «Tolerancia al conciliar la liquidación», 0,50 por defecto.'],
        ['¿Por qué no hay importación automática?', 'Viator, GetYourGuide y Civitatis no ofrecen una API pública de liquidaciones: el archivo se descarga de su extranet.'],
    ], ['liquidacion', 'ota', 'pago', 'comision', 'conciliar', 'diferencia', 'viator', 'getyourguide', 'civitatis']),
];
