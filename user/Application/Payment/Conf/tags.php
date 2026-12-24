<?php

require_once dirname(__DIR__, 4) . '/shared/PaymentDispatchGuardBehavior.php';

return [
    'url_dispatch' => [\Dhpay2\Security\PaymentDispatchGuardBehavior::class],
];
