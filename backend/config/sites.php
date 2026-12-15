<?php

return [
    'domain' => env('SITES_DOMAIN', 'localhost'),
    'key_header' => 'X-KipuControl-Key',
    'cart_cookie' => 'ah_cart',
    'reserved_subdomains' => array_values(array_filter(array_map('trim', explode(',', (string) env('SITES_RESERVED_SUBDOMAINS', 'www,api,app,admin,cdn,mail,static,smtp,imap,ftp,ns1,ns2,sitio,sitios,vitrina,plataforma,consola,soporte,ayuda,status,acme,sites'))))),
    'cname_target' => env('SITES_CNAME_TARGET', ''),
    'public_ip' => env('SITES_PUBLIC_IP', ''),
    'verify_record' => env('SITES_VERIFY_RECORD', '_kipucontrol-verify'),
];
