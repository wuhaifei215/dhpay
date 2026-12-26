<?php
namespace Admin\Controller;

use Common\Service\TestOrder;

class TestOrderController extends BaseController
{
    public function payin()
    {
        $this->order(false);
    }

    public function payout()
    {
        $this->order(true);
    }

    private function order($payout)
    {
        header('Cache-Control: no-store');
        header('X-Frame-Options: SAMEORIGIN');
        if (!TestOrder::canAccess()) {
            http_response_code(403);
            return $this->ajaxReturn(['error' => '无测试下单权限'], 'JSON');
        }
        $action = $payout ? 'payout' : 'payin';
        $slot = 'test_order_' . UID . '_' . $action;
        if (IS_GET) {
            try {
                $this->assign('notifyUrl', TestOrder::notifyUrl());
            } catch (\InvalidArgumentException $e) {
                return $this->error($e->getMessage());
            }
            $this->assign('title', $payout ? '代付测试下单' : '代收测试下单');
            $this->assign('payout', $payout);
            $this->assign('merchant', TestOrder::MEMBER);
            $this->assign('channels', TestOrder::channels($payout));
            $this->assign('orderToken', $this->issueToken($slot));
            return $this->display('TestOrder/form');
        }

        $ticket = session($slot);
        $token = $_POST['order_token'] ?? '';
        if (!IS_POST || !is_string($token) || empty($ticket['value']) || $ticket['expires'] < time()
            || !hash_equals($ticket['value'], $token)) {
            http_response_code(403);
            return $this->ajaxReturn(['error' => '页面已过期或已提交，请刷新后重试。'], 'JSON');
        }
        session($slot, null);
        try {
            if (($_POST['confirmed'] ?? '') !== '1') {
                throw new \InvalidArgumentException('请确认下单信息。');
            }
            $result = TestOrder::prepare($_POST, $payout);
        } catch (\InvalidArgumentException $e) {
            $result = ['error' => $e->getMessage()];
        }
        $result['token'] = $this->issueToken($slot);
        return $this->ajaxReturn($result, 'JSON');
    }

    private function issueToken($slot)
    {
        $token = bin2hex(random_bytes(32));
        session($slot, ['value' => $token, 'expires' => time() + 900]);
        return $token;
    }
}
