<?php
namespace Home\Controller;

use Common\Service\TestOrder;

// 商户 API 的公开回执，仅返回确认或展示验签结果，不提供下单操作。
class TestReceiptController extends \Think\Controller
{
    public function notify()
    {
        header('Content-Type: text/plain; charset=utf-8');
        if (!IS_POST || !TestOrder::validReceipt($_POST)) {
            http_response_code(403);
            exit('FAIL');
        }
        exit('OK');
    }

    public function result()
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        $data = IS_POST ? $_POST : $_GET;
        if (!TestOrder::validReceipt($data)) {
            http_response_code(403);
            exit('未能验证测试订单回执，请在后台查看订单状态。');
        }
        $message = $data['returncode'] === '00' ? '支付成功' : '支付未成功';
        exit($message . '，商户订单号 ' . $data['orderid']);
    }
}
