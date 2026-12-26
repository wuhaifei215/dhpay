<?php
namespace Dhpay2\Security;

trait TradeRequestGuard
{
    // 只使用 Web 服务器确认的地址，避免空值触发白名单函数的 IP 回退逻辑。
    private function tradeClientIp($error)
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (!is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $this->showmessage($error);
        }
        return $ip;
    }

    private function verifyTradeSignature(array $request, $sign, $error)
    {
        $expected = $this->createSign($this->merchants['apikey'], $request);
        if (!is_string($sign) || !hash_equals($expected, $sign)) {
            $this->showmessage($error);
        }
    }
}
