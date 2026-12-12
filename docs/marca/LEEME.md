# Marca KipuControl

Los archivos de esta carpeta son el logotipo oficial, recortados del original que entregó el cliente. Fondo transparente.

| Archivo | Qué es | Dónde usarlo |
| --- | --- | --- |
| `kipucontrol-horizontal.png` | Logotipo completo: isotipo más texto | Cabecera del back-office, correos, documentos generados, landing |
| `kipucontrol-isotipo.png` | Solo la «K», cuadrado | Icono de la aplicación móvil, avatar, espacios angostos |
| `kipucontrol-isotipo.svg` | La «K» en vector, sin placa | Impresos, piezas grandes, punto de partida para el diseñador |

## Colores

Medidos sobre el archivo original. Son los dos únicos colores de la marca.

| Color | Hex | Uso |
| --- | --- | --- |
| Azul KipuControl | `#023577` | Color principal: el trazo de la «K», la palabra «Kipu» |
| Naranja KipuControl | `#FE7502` | Acento: la cuña inferior de la «K», la palabra «Control» |
| Azul cielo | `#2E8BE6` | Color de apoyo. No está en el logotipo |

El azul cielo no viene del logotipo: se agregó porque el azul de marca solo, en superficies grandes, queda plano. Se usa en degradados —la franja superior del menú y el título de pantalla— y como paso intermedio hacia el naranja. **No lo use como color de texto sobre fondo claro:** da 3,56:1 y solo cumple para texto grande.

En modo oscuro el azul cielo se aclara a `#58A6F0` para que siga leyéndose.

### El resto de la paleta

Derivada de los dos colores del logotipo. El número es el contraste sobre blanco; todos cumplen AA en el uso que se indica.

| Rol | Hex | Contraste | Para qué |
| --- | --- | --- | --- |
| Tinte 3 · ciruela | `#8A2D6B` | 7,87:1 | Tinte de sección |
| Tinte 4 · turquesa | `#0E7F76` | 4,87:1 | Tinte de sección. Es el que mejor convive con el azul y el naranja a la vez |
| Verde · correcto | `#12875C` | 4,52:1 | Pagado, confirmado, cupo libre |
| Ámbar · atención | `#96640F` | 5,09:1 | Avisos |
| Rojo · error | `#D1324F` | 4,91:1 | Errores y bloqueos |
| Azul · informativo | `#1B6FC4` | 5,10:1 | Mensajes informativos |

Tres cosas que conviene no deshacer al tocar estos valores:

**El ámbar es oscuro a propósito.** Comparte tono con el naranja de marca, así que lo único que los separa es la luminosidad. Si lo aclara, un aviso pasa a parecer un botón de acción.

**El rojo está corrido hacia el rosa.** Un rojo más cálido se confundiría con el naranja de marca en una tabla llena de estados.

**El tinte 3 era rojo y ahora es ciruela.** El valor anterior, `#B3263E`, estaba a siete grados de tono del rojo de error: una tarjeta de sección parecía un error. La ciruela está a veintinueve grados y ya no se confunden.

Si existe un manual de marca con valores oficiales, esos mandan sobre estos: lo de arriba sale de muestrear el PNG, no de una especificación.

## En la aplicación

`web/public/marca/kipucontrol.svg` es la marca que sirve la aplicación: la misma «K» sobre una placa blanca redondeada. La placa no es un capricho. El menú lateral es azul oscuro en los dos temas, y sobre ese fondo el azul del logotipo casi desaparece; la placa lo resuelve sin inventar una versión invertida. Sobre fondo blanco la placa no se nota.

Ese SVG salió de vectorizar el PNG del cliente, no del archivo original del diseñador. Funciona y se ve limpio hasta 16 px, pero **conviene pedir el vector original** y reemplazarlo: el isotipo son formas geométricas simples y un vector hecho a mano siempre queda mejor que un trazado automático.

`kit.svg` y `prototipo.svg` siguen ahí como alternativas en el selector de logo de la consola. Ya no son el valor por omisión.
