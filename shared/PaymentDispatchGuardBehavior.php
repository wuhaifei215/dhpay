<?php

namespace Dhpay2\Security;

final class PaymentDispatchGuardBehavior
{
    public function run(&$params)
    {
        // 只限制 Payment 模块的 HTTP 入口。正常下单通过 R() 内部调用，不经过路由分发。
        if (!IS_CLI && strcasecmp(ACTION_NAME . C('ACTION_SUFFIX'), 'PaymentExec') === 0) {
            http_response_code(403);
            exit;
        }
    }
}
