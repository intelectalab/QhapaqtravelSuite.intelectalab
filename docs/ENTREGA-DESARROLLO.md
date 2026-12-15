# Entrega a desarrollo · diciembre de 2026

El producto se llama **KipuControl** y se servirá desde `kipucontrol.com`. El logotipo y los colores de marca están en `docs/marca/`. Hoy el despliegue apunta a `kipucontrol.intelectalab.com`; el cambio está en la incidencia #50.

Mapa del trabajo pendiente tras la auditoría del 10 y 11 de diciembre de 2026 sobre el commit `79fc083`.

El detalle de cada punto —evidencia, propuesta de diseño y criterio de aceptación— está en la incidencia correspondiente del repositorio. Este documento da el orden, las dependencias y lo que hay que decidir antes de programar.

## Paso cero: activar la guía de Claude

El repositorio trae `docs/GUIA-PARA-CLAUDE.md`, que resume la arquitectura, los comandos y las cinco reglas que no se rompen. Claude Code lo lee solo si se llama `CLAUDE.md` y está en la raíz:

```bash
cp docs/GUIA-PARA-CLAUDE.md CLAUDE.md
```

Hay que hacerlo una vez por copia del repositorio. `.gitignore` ignora `CLAUDE.md` y `AGENTS.md` en cualquier carpeta, así que el archivo de la raíz no se sube y cada quien lo arma de su lado. Si prefieren que vaya versionado y que nadie tenga que copiarlo, hay que quitar esas líneas de `.gitignore`; es una decisión del equipo.

## Lo primero de todo: el CI está bloqueado

La incidencia **#51** tiene que resolverse antes que cualquier otra cosa. `composer audit` falla por avisos de seguridad de Laravel publicados el 9 de diciembre, y eso bloquea **todos** los pull requests, incluidos los que no tocan el backend.

Es un cambio de una línea: `cd backend && composer update laravel/framework`. Hasta que esté hecho, nada se puede fusionar con el CI en verde.

## La marca ya está aplicada

El **PR #53** trae el logotipo real y la paleta, y además contiene todo lo del PR #44: la documentación de entrega, las incidencias y el prototipo. **Fusionando el #53 no hace falta fusionar el #44.**

Qué trae, en concreto:

- El logotipo oficial en `web/public/marca/kipucontrol.svg`, ya como valor por omisión del selector de logo. Antes se servía un cuadro azul con un paisaje que no tenía nada que ver con KipuControl, y que además se publicaba como logotipo del sitio en los datos estructurados.
- La paleta derivada del logotipo: azul `#023577`, naranja `#FE7502` y el resto, todos con su contraste medido. Está en `docs/marca/LEEME.md` y se puede ver de un vistazo abriendo `docs/marca/paleta.html`.
- Colores planos. No hay degradados en el back-office, ni violetas. Es decisión del cliente.

**Hasta dónde llega la paleta.** El back-office y la landing comparten `web/src/app/globals.css` y no tienen colores propios: un token los cambia a los dos. El catálogo de plantillas de sitio y el sitio público de cada agencia **quedan fuera a propósito** —son la cara del cliente ante sus viajeros, no la de KipuControl— y las agencias que ya existen no se ven afectadas en ningún caso. Está detallado en `docs/marca/LEEME.md`.

Antes de tocar un color, lea la sección «Tres pares que se parecen» de `docs/marca/LEEME.md`. Hay tres parejas que comparten tono y se distinguen por luminosidad o por saturación: si alguien «corrige» uno de esos valores acercándolo al otro, los dos dejan de distinguirse.

**Lo que queda abierto de marca:** la incidencia **#52** (pedir el vector original al diseñador, icono de la aplicación móvil, logotipo en correos y documentos generados) y la **#54** (el sistema de diseño de `docs/kit/design/` todavía tiene un tercer juego de colores, distinto del logotipo y del que renderiza la aplicación).

## Después: dos decisiones de negocio

Ninguna de las dos es técnica, y las dos bloquean trabajo. Conviene tomarlas antes de abrir cualquier rama.

**Proveedor OSE.** Bloquea las incidencias #2 y #3, que son las únicas que impiden salir a producción. Hasta que esté elegido, nada avanza en facturación.

**Cómo se parte el nombre de persona.** Dos campos (nombres, apellidos) o tres (nombres, apellido paterno, apellido materno). Bloquea #4, y #4 bloquea a #24. Migrar con datos cargados cuesta mucho más que definirlo ahora.

## Orden sugerido

### Fase 1 · Antes del primer cliente en producción

Lo que sale caro si se deja para después, porque implica migrar datos ya cargados.

| # | Qué | Por qué ahora |
| --- | --- | --- |
| #51 | Actualizar Laravel | Bloquea el CI de todos los PR |
| #2 | Adaptador real de OSE | Sin esto no se puede operar legalmente en Perú |
| #3 | Emisión SUNAT de la factura de plataforma | Sin esto no se puede cobrar la suscripción |
| #4 | Separar nombres y apellidos | Migrar con datos cargados cuesta mucho más |
| #5 | Cifrar el documento del pasajero | Mismo motivo, más la Ley 29733 |
| #18 | Consolidación de salidas compartidas (SIC) | Cambio de modelo de datos |
| #6 | Teléfono en formato E.164 | Migración de datos |
| #34 | Cerrar la atribución del anuncio al ingreso | Lo que no se capturó no se recupera después |

Las tres últimas son chicas y conviene agruparlas con #4 en una sola entrega sobre el modelo de datos de personas.

### Fase 2 · Conversión y operación diaria

Lo que más mueve el negocio una vez que el producto puede vender.

| # | Qué |
| --- | --- |
| #33 | Reloj de primera respuesta sobre el lead |
| #35 | Cadencia de seguimiento para la cotización enviada |
| #26 | Reducir los campos obligatorios al registrar un lead |
| #27 | Permitir registrar actividades que ya ocurrieron |
| #19 | Hoja de ruta y lista de recojo |
| #20 | Documentos del pasajero en más de un idioma |
| #39 | Enlazar los errores de regla con su artículo de ayuda |

### Fase 3 · Distribución

La capa donde el producto compite con Bókun, Rezdy y similares. Es la apuesta comercial, no una corrección.

| # | Qué | Depende de |
| --- | --- | --- |
| #50 | Apuntar el despliegue a `kipucontrol.com` | Antes que #45, define el dominio |
| #13 | Conector real de OTA | — |
| #14 | Conciliación de liquidaciones de OTA | #13 |
| #31 | Webhooks de lead y de oportunidad | — |
| #30 | Plugin de WordPress | #34 |
| #32 | Conector de Zapier y Make | #31 |
| #15 | Inventario dinámico de terceros | — |
| #45 | **Épica:** sitio de la agencia en subdominio y dominio propio | #50 |

### Fase 4 · El resto

Todo lo demás, por etiqueta de prioridad. Son mejoras acotadas que no bloquean nada: #7, #8, #9, #10, #11, #12, #16, #17, #21, #22, #23, #24, #25, #28, #29, #36, #37, #40, #41, #42, #43, #52, #54.

## Dependencias que conviene no romper

```
#4  (nombres)        → #24 (exportar rooming)
#50 (dominio)        → #45 (épica dominios)
#45 (épica dominios) → #46 #47 #48 #49
#46 + #49            → el subdominio por agencia, entregable solo
#47 + #48            → el dominio propio del cliente
#13 (conector OTA)   → #14 (conciliación)
#18 (salidas SIC)    → #19 (hoja de ruta, para servicios compartidos)
#31 (webhooks lead)  → #32 (Zapier y Make)
#34 (atribución)     → #30 (plugin de WordPress)
```

`#19` sirve para servicios privados sin esperar a `#18`; conviene entregarla así y ampliarla después.

## Cuatro criterios que se repiten en varias incidencias

Aparecen en más de una y conviene tenerlos presentes antes de empezar, porque cambian el diseño:

**Avisar, no bloquear.** En #18 (aforo), #23 (especialidad del guía) y #25 (cruces de horario). Si el sistema impide guardar, operaciones trabaja por fuera del sistema o quita el dato que estorba, y se pierde justo la información que hacía útil la validación.

**Compatibilidad hacia atrás en el modelo de datos.** En #4 se agrega `full_name` como columna generada; en #18 las órdenes por reserva no se tocan y la salida compartida se agrega al lado; en #26 se usa un valor `sin_clasificar` en lugar de volver nulas tres columnas. El patrón es el mismo: lo nuevo se suma, lo existente sigue funcionando sin cambios.

**El filtro por rol no se salta.** En #43 la recuperación del asistente de IA tiene que pasar por `HelpLibrary`, que ya filtra por rol, y no consultar `help_articles` directamente. En #29 una vista compartida define el filtro, nunca el acceso.

**Separar mensaje comercial de mensaje de servicio.** En #37, al volver configurables las automatizaciones, el propósito debe quedar fijado por tipo y no ser campo libre: un mensaje de servicio llega aunque la persona se haya dado de baja de la publicidad, y uno comercial no.

## Lo que la auditoría encontró bien resuelto

No hace falta tocarlo, y conviene no romperlo al avanzar con lo anterior:

- **RLS por tenant** con verificación que falla el despliegue si una tabla queda sin política.
- **CI** con Pint, PHPStan, Pest, cobertura de escrituras, comparación contra el contrato, validación del esquema y roles sin `BYPASSRLS`.
- **Dinero con `BigDecimal`** en toda la cadena, con montos como texto en la API.
- **Pasarelas de pago reales**: Izipay, Culqi, Niubiz y MercadoPago, por cuenta de cada agencia.
- **Allotments** con tipos hotel, tren y entrada, días de liberación, y restricción GiST que impide contratos solapados.
- **Sistema de ayuda**: más de setenta artículos, panel contextual por pantalla filtrado por rol, 398 ayudas en línea y 148 estados vacíos.
- **Higiene del código**: nueve marcas `TODO` o `FIXME` en todo el repositorio.

## Referencias

- `CLAUDE.md` — reglas y comandos del repositorio.
- `docs/CONVENCIONES.md` — convenciones técnicas y plantilla de especificación de módulo.
- `docs/04-HALLAZGOS-Y-DECISIONES.md` — decisiones previas y sus motivos.
- `docs/RUTAS-PROPIAS.md` — rutas fuera del contrato, pendientes de alinear (#10).
