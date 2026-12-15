<?php

return array(
    'id' =>             'turnstile:challenge', # notrans
    'version' =>        '0.1-demo',
    'name' =>           /* trans */ 'Cloudflare Turnstile',
    'author' =>         'Demo',
    'description' =>    /* trans */ 'Asks for a Cloudflare Turnstile check before a password is tried on the
                        agent sign-in, the customer sign-in and the system status subscribe form.',
    'url' =>            'https://developers.cloudflare.com/turnstile/',
    'plugin' =>         'turnstile.php:TurnstilePlugin',
);
