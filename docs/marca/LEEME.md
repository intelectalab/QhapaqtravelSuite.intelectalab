# Marca KipuControl

Los archivos de esta carpeta son el logotipo oficial, recortados del original que entregó el cliente. Fondo transparente.

| Archivo | Qué es | Dónde usarlo |
| --- | --- | --- |
| `kipucontrol-horizontal.png` | Logotipo completo: isotipo más texto | Cabecera del back-office, correos, documentos generados, landing |
| `kipucontrol-isotipo.png` | Solo la «K», cuadrado | Icono de la aplicación móvil, avatar, espacios angostos |
| `kipucontrol-isotipo.svg` | La «K» en vector, sin placa | Impresos, piezas grandes, punto de partida para el diseñador |

## Colores

Los dos primeros salen de muestrear el archivo original del logotipo. Los otros dos son de apoyo: el azul de marca es demasiado oscuro para un enlace, y hacía falta un acento secundario que no compitiera con el naranja.

| Color | Hex | Uso |
| --- | --- | --- |
| Azul KipuControl | `#023577` | Color principal: el trazo de la «K», la palabra «Kipu» |
| Naranja KipuControl | `#FE7502` | Acento: la cuña inferior de la «K», la palabra «Control» |
| Azul claro | `#1B6FC4` | Enlaces y mensajes informativos |
| Gris azulado | `#4A5F7A` | Acento secundario: comisiones, pasarelas, campañas |

**Colores planos, sin degradados.** No hay ni uno en la interfaz del back-office: ni en la franja del menú, ni en los títulos, ni de fondo. Tampoco hay violetas ni índigos. Las dos cosas son decisión del cliente y conviene no reintroducirlas.

Los degradados que sí quedan en el código son funcionales y no se tocan: el velo oscuro sobre una fotografía para que el texto encima se lea, las tramas rayadas que marcan un cupo retenido o una temporada inactiva, y los paisajes de relleno del sitio público de la agencia.

### El resto de la paleta

Derivada de los dos colores del logotipo. El número es el contraste sobre blanco; todos cumplen AA en el uso que se indica.

| Rol | Hex | Contraste | Para qué |
| --- | --- | --- | --- |
| Tinte 3 · vino | `#8C2A42` | 8,32:1 | Tinte de sección |
| Tinte 4 · turquesa | `#0E7F76` | 4,87:1 | Tinte de sección. Es el que mejor convive con el azul y el naranja a la vez |
| Verde · correcto | `#12875C` | 4,52:1 | Pagado, confirmado, cupo libre |
| Ámbar · atención | `#96640F` | 5,09:1 | Avisos |
| Rojo · error | `#D1324F` | 4,91:1 | Errores y bloqueos |
| Azul · informativo | `#1B6FC4` | 5,10:1 | Mensajes informativos |

## Hasta dónde llega esta paleta

Esto es lo que más fácil se rompe por error, así que conviene tenerlo claro antes de tocar un color.

**Lleva los colores de KipuControl:**

| Qué | Por qué |
| --- | --- |
| El back-office de la plataforma | Es el producto |
| La landing pública del producto | Es el producto |
| Correos y documentos generados | Los firma KipuControl |
| El escritorio de una agencia nueva | Arranca con los colores del producto hasta que la agencia ponga los suyos (`Branding::DEFAULTS`) |

La landing y el back-office **comparten `web/src/app/globals.css`** y ninguno de los dos tiene colores escritos por su cuenta. Cambiar un token los cambia a los dos a la vez: no hay que tocarlos por separado, y tocarlos por separado es justamente lo que los desalinea.

**NO lleva los colores de KipuControl:**

| Qué | Por qué |
| --- | --- |
| El catálogo de plantillas de sitio | Cada plantilla tiene su propia paleta, pensada para el viajero. No se tocan |
| El sitio público de una agencia | Es la cara del cliente ante sus viajeros, no la de KipuControl (`SiteDesign`) |
| Las agencias que ya existen | Tienen sus colores guardados. Nada de esto las toca |

El sitio público de una agencia nueva arranca con los valores neutros de siempre, `#e8a33d` y `#26357a`. **No los alinee con la marca de KipuControl**: que el sitio de una agencia de viajes se parezca al de su proveedor de software es un error, no una coherencia.

### Quién manda en cada sitio

Tres colores y tres trabajos distintos. Ninguno hace el trabajo de otro.

| Elemento | Color |
| --- | --- |
| Menú lateral, títulos | Azul de marca `#023577` |
| Botón de acción principal | Turquesa `#0C6F68` con texto blanco (`--action`) |
| Avatar de la agencia, contadores, barra de sección abierta | Naranja `#FE7502` |
| Botón secundario | Blanco con borde gris |

El botón principal pasó por tres colores antes de quedar en turquesa, y conviene saber por qué, para no volver atrás:

**Naranja relleno.** Cumplía contraste con su tinta oscura, 6,33:1, pero un bloque naranja saturado de ese tamaño domina la tarjeta y le quita peso a todo lo demás.

**Azul de marca.** Resolvía el peso, 11,81:1, pero dejaba el producto azul de punta a punta: menú azul, título azul y botón azul.

**Turquesa.** Rompe la monotonía sin agregar un color nuevo —ya era el tinte de Operaciones—, conjuga con el azul del menú y con el naranja, y queda en 6,02:1. En modo oscuro se aclara a `#118178` para que el botón se despegue del fondo.

**No apague el naranja.** Con el botón en azul le quedan tres trabajos y los tres son chicos. Además, sobre el menú azul el naranja está en 4,36:1, justo encima del mínimo de 3:1 que le corresponde por no ser texto: bajarle la saturación al 80 % lo deja en 3,73:1 y la barra de sección se empieza a perder. El naranja del logotipo, tal cual, es el que mejor funciona ahí.

**El naranja nunca como texto chico.** Sobre el menú azul da 4,36:1 y sobre blanco 2,71:1: en los dos casos queda por debajo del mínimo para texto. El rótulo de la pantalla actual en el menú iba en naranja y pasó a blanco al 80 %.

`analisis-contraste.html` tiene las 17 combinaciones del back-office medidas una por una. Ábralo con doble clic.

### Tres pares que se parecen, y por qué

Sin violetas y sin degradados quedan menos tonos libres de lo que parece, así que tres pares comparten tono. Lo que los separa no es el color:

**El ámbar y el naranja de marca.** Los separa la luminosidad: el ámbar es bastante más oscuro. Si lo aclara, un aviso pasa a parecer un botón de acción.

**El vino y el rojo de error.** Igual: el vino está a 8,32:1 y el rojo a 4,91:1. El valor anterior del tinte 3 era `#B3263E`, casi idéntico al rojo de error, y una tarjeta de sección parecía un error.

**El gris azulado y el azul informativo.** Aquí los separa la saturación: 24 % contra 76 %. El gris está apagado a propósito.

Si alguien «corrige» uno de estos seis valores acercándolo a su pareja, los dos dejan de distinguirse.

## En la aplicación

`web/public/marca/kipucontrol.svg` es la marca que sirve la aplicación: la misma «K» sobre una placa blanca redondeada. La placa no es un capricho. El menú lateral es azul oscuro en los dos temas, y sobre ese fondo el azul del logotipo casi desaparece; la placa lo resuelve sin inventar una versión invertida. Sobre fondo blanco la placa no se nota.

Ese SVG salió de vectorizar el PNG del cliente, no del archivo original del diseñador. Funciona y se ve limpio hasta 16 px, pero **conviene pedir el vector original** y reemplazarlo: el isotipo son formas geométricas simples y un vector hecho a mano siempre queda mejor que un trazado automático.

`kit.svg` y `prototipo.svg` siguen ahí como alternativas en el selector de logo de la consola. Ya no son el valor por omisión.
