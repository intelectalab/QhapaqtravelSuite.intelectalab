=== KipuControl ===
Contributors: kipucontrol
Tags: booking, tours, travel agency, widget, utm
Requires at least: 6.1
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Embed your travel agency booking widget with a block or a shortcode, verify your domain without touching DNS and keep the campaign source on every lead.

== Description ==

KipuControl is the management platform for travel agencies. This plugin connects your WordPress site to your KipuControl account:

* A settings page where you paste the connection key generated in Channels > Web integration.
* A "Widget de reservas" block for the block editor and the `[kipucontrol]` shortcode for classic themes and page builders.
* Automatic domain verification: the plugin publishes a one-time token on your site and KipuControl reads it. No DNS record or file upload needed.
* Campaign attribution: UTM parameters and ad click types (Google, Meta, TikTok) of the visit are kept for the session and sent with the booking or lead, even if the visitor books on another page.
* Daily sync of your account settings, so a rotated public key or new products reach the site without manual changes.

== External services ==

This plugin connects to the KipuControl API of the account that issued the connection key (the server address is part of the key).

* When you connect the site, once a day afterwards, and when you press "Sincronizar ahora", it sends the site home URL and the plugin version to obtain the widget settings (public key, products, colors, language) and to verify the domain.
* During verification the KipuControl server requests `/?rest_route=/kipucontrol/v1/verificacion` on your site to read the verification token.
* On pages that show the widget, the visitor's browser loads the widget script and the booking form from your KipuControl account host. UTM parameters, the ad click type, the referring page and the current path are sent with the widget request so the agency knows which campaign produced the lead.

The attribution data is kept in the browser session storage (no cookies) and is deleted when the tab is closed.

Terms of service: https://kipucontrol.com/terminos
Privacy policy: https://kipucontrol.com/privacidad

== Installation ==

1. Upload the plugin and activate it.
2. In KipuControl go to Channels > Web integration > Methods and press "Generar clave" on the WordPress card.
3. In WordPress go to Settings > Widget de reservas, paste the key and press "Conectar". The domain is verified automatically.
4. Add the "Widget de reservas" block or the `[kipucontrol]` shortcode to any page.

== Frequently Asked Questions ==

= Which shortcode attributes are available? =

`producto` (product code), `modo` (`producto` or `catalogo`), `categoria`, `metodo` (`webcomponent`, `iframe`, `script` or `link`), `texto` (button text), `idioma` (`es` or `en`), `moneda` (`PEN` or `USD`). Without attributes the values configured in your account are used.

= The domain stays pending =

A security plugin or a firewall may be blocking the WordPress REST API. Allow `/?rest_route=/kipucontrol/v1/verificacion` and press "Verificar de nuevo". You can also verify the domain with a DNS TXT record from KipuControl.

== Changelog ==

= 1.0.0 =
* First version: settings page, block, shortcode, automatic domain verification and campaign attribution.
