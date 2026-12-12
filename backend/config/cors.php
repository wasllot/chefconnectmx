<?php

declare(strict_types=1);

/*
 * El navegador nunca habla con la API: el front (Next.js) la llama desde su servidor, donde CORS no aplica. Por eso no se
 * permite ningún origen. Si algún día un cliente de navegador la usa directamente, agrega aquí su origen explícito.
 */
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
