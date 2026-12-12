# Marca KipuControl

Los archivos de esta carpeta son el logotipo oficial, recortados del original que entregó el cliente. Fondo transparente.

| Archivo | Qué es | Dónde usarlo |
| --- | --- | --- |
| `kipucontrol-horizontal.png` | Logotipo completo: isotipo más texto | Cabecera del back-office, correos, documentos generados, landing |
| `kipucontrol-isotipo.png` | Solo la «K», cuadrado | Favicon, icono de la aplicación móvil, avatar, espacios angostos |

## Colores

Medidos sobre el archivo original. Son los dos únicos colores de la marca.

| Color | Hex | Uso |
| --- | --- | --- |
| Azul KipuControl | `#023577` | Color principal: el trazo de la «K», la palabra «Kipu» |
| Naranja KipuControl | `#FE7502` | Acento: la cuña inferior de la «K», la palabra «Control» |

Si existe un manual de marca con valores oficiales, esos mandan sobre estos: lo de arriba sale de muestrear el PNG, no de una especificación.

## Lo que falta

`web/public/marca/` todavía tiene dos marcas provisionales (`kit.svg` y `prototipo.svg`) que son figuras genéricas sin relación con KipuControl, y son las que la aplicación sirve hoy a través de `web/src/lib/brand.ts`. Hay que reemplazarlas por la marca real en SVG. Está levantado como incidencia en el repositorio.

Para el SVG conviene pedir el vector original al diseñador en lugar de vectorizar el PNG: el isotipo son formas geométricas simples y un trazado automático deja los bordes sucios.
