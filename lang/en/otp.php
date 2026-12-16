<?php

declare(strict_types=1);

return [
    // The SMS that carries a one-time code; keep it within one segment (160 characters in GSM-7).
    'sms' => 'Your :app code is :code. It expires in :minutes minutes.',
];
