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
