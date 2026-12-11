<?php

namespace Pay\Controller;

use R97\Payment\DoPayClient;

require_once dirname(__DIR__, 4) . '/shared/DoPayClient.php';

/** DoPay 巴西 BRL / PIX 代收。 */
class DoPayController extends PayController
{
    private $code = 'DoPay';
    private $gateway = 'https://brl.dopay888.com';
    // DoPay 平台公钥与商户私钥，直接保存完整 PEM。
    private $platformPublicKey = '-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAzB8BrCIgyhv7cPFRLE+3
flZ0zI6yYpk6y2wLkVzZyfUsZ4zlMJEf/3yrbKivRTM2Jqsp/GPy7BVKjA/bB0WC
3WvXG5Quf9z/6fx32+pcv0VPBVHK7FlNio5qTV2KJ7Crf1DPYMbvQ3PN+08MijvE
C7jVAtwEFyiSfkiRgHo0vR0O6+4lsYe/cE7+CRD2RqWP5+KDKwauR6kKuth/1qCP
qUL7xa0nxJLGEIzgqYem8xuHnBlGYIsMH2WFwfzDu3hOZpvrHonyuedbNCVxfFUm
MuB6cnxGqgKGvaXPESvwyKUbedNNh8XJE85HgzMMXNGgR4ySly85EsSSKRU/oZ22
ywIDAQAB
-----END PUBLIC KEY-----';
    private $merchantPrivateKey = '-----BEGIN PRIVATE KEY-----
MIIEvQIBADANBgkqhkiG9w0BAQEFAASCBKcwggSjAgEAAoIBAQDNu5SmubPGh36L
Ak2kOpixPftRk+k7uHdIwAbZYDRBenBf0Fv92FIIoSavaE6R1UBqIYHOhJY6X3wO
awB8DjD8FUXK8aXK9ymYo/edfrOQMWgDAF/kdN5GqodMYmyXYUUc3fVFNIdGEAqi
DQzdh4xbBJ0YpW8qbfIYuBFavcIkhA/PcUDfBJ2KNQO0lTNG0ZqlQTD0QTcXzkXG
NDVO5B9FFCsODPOhNHmpV6xiUYuGhJbZGkbvPCa/v7xRMVsrCV/wwTNjsadn6vGp
B/VFf6HQaSbpLphaQ6NTwZzWwekCqWPeXCpaHekRufFkQ9wfD4c99C1IG39RhvZd
JsFaEIvDAgMBAAECggEAAsMyC8sSjufi2xr8z+e5hSe/6CiESTkA4QkzDlgsW3S5
bY/urEnrUBJZ4qET7QFgDAzHIW7GVaJSmB73srK+FaRze3YjM8Z92H7bJFI/NwBy
1Rd8MiUflvNTPcNUkfPMacbRNEywRFCS0/o44gCf8djuAxa1l2xCg/J0yTMjGDpn
kQMYoAt7v2UdZv/CPoJSGgzDve8hmkoIMHQT5XzAATtmVLlBNk9rx7j9rzUM00ma
VD+qw1bATHLUZdBXf22ycFF9uobYmZHMgKM1Q4zCmdklu9l6AhiHTCcDpE/YkIFW
TfrpiJldflognT/CiL7Q1ZfdRjuPup8Js86oP0DugQKBgQDudccJHwUahILtPxZq
TRtV3st9Tu3Vh7zj7HWRGL0TXpBJiHmqYU8yMMOO+CQi9GuM2nOBWut1AnGktIS7
N+0/xIMeBb/07SG58pKgEoyPdVXOOYgmUB0Qe7YDNswMUVGa8UcI2HzagttCfwRu
g8idlfnN1Lu0YcaA0Fe2sCi8BwKBgQDc3Yt8p4e3tlFGIooPTCp0YGO517CbVNQm
8hp3ib8MfMwnTddgphyGjnadW2sSXQcdPOg5EYwlLBqlY3Dl1avflidg/4W7qvX/
JkBqgXzrMmvnhf0tgm5QUY38ut9/f+q/0M0gfCGcmp3R/Glh0r0k4fTiVOBivOkX
oaZMb2F7ZQKBgQCdcLm29foipfbjuVGNYdd4fJ8R3vj8kKBQRCDjadf8X+UYB7l8
mr71Pmj/jiodwg74corsjyEColhyDJXOHoDQJ2kCe31fsukfol7YvSZ82VWL0URp
N1/ZMDTeLmHOiCo/CKqD1puokdk+MCq25N+h3BGQqrI7yIqNJgGjpu9eJQKBgA38
YXbVTPzPKLpeOYvacN3JtMbx55cOehi1QAPNzzFFPdBHV5ohKrFCmDRCs7cH+Qla
8AGdINjBwDY049NKAoY4BepYg+lsXAN6Mp4L8RMbsEWK8ItPNRkU8P7N/pUeToky
+apS8fXuvIuthibRp3SMcmtaoJLgD4qVi+hPLUcZAoGACkW0MkITf68UlTE9BWw/
dOpKvrTVbVBio+JswcfnG2iNfLM/AhHrdaiNcaZsHPvkcPuq1awiR4i9qlP+8lyN
FXjU58yNkgh5vFsQl3r8g/a1POuwBTzpwIrHjdHsnVvGxbIgzPPKGmuQU2v15J4V
qAo0KABZA+lffPMc5xHgbNg=
-----END PRIVATE KEY-----';

    public function Pay($array)
    {
        $external = I('request.pay_orderid', '');
        $return = $this->orderadd(array(
            'code' => $this->code,
            'title' => 'DoPay',
            'exchange' => 1,
            'gateway' => $this->gateway,
            'orderid' => '',
            'out_trade_id' => $external,
            'channel' => $array,
            'body' => I('request.pay_productname', ''),
        ));
        if (isset($return['status']) && $return['status'] === 'error') {
            $this->showmessage($return['errorcontent']);
            return;
        }
        $url = '';
        $params = array();
        $upstream = array();
        $start = microtime(true);
        try {
            $merchant = $this->merchantId($return['mch_id']);
            $params = array(
                'mchId' => $merchant,
                'mchOrderNo' => (string)$return['orderid'],
                'amount' => DoPayClient::amount($return['amount']),
                'notifyUrl' => (string)$return['notifyurl'],
            );
            if (!empty($return['callbackurl'])) {
                $params['callbackUrl'] = $return['callbackurl']
                    . (strpos($return['callbackurl'], '?') === false ? '?' : '&')
                    . 'orderid=' . rawurlencode($return['orderid']);
            }
            // 可选实名字段沿用 pay_attach JSON；平台原有商户签名不包含此扩展字段。
            $attach = I('request.pay_attach', '');
            $extra = is_string($attach) ? json_decode($attach, true) : null;
            if (!is_array($extra) && is_string($attach)) {
                $extra = json_decode(htmlspecialchars_decode($attach, ENT_QUOTES), true);
            }
            foreach (array('name', 'cpf', 'extend') as $field) {
                if (is_array($extra) && isset($extra[$field]) && is_string($extra[$field]) && $extra[$field] !== '') {
                    $params[$field] = $extra[$field];
                }
            }
            log_place_order($this->code, $return['orderid'] . '----网关配置', (string)$return['gateway']);
            $url = DoPayClient::endpoint($return['gateway'], '/in/submit');
            log_place_order($this->code, $return['orderid'] . '----提交',
                json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            log_place_order($this->code, $return['orderid'] . '----提交地址', $url);
            $upstream = (new DoPayClient($this->keyConfig($return)))->request($url, $params);
            if ($upstream['code'] !== 0) {
                throw new \RuntimeException($upstream['message']);
            }
            $data = $upstream['data'];
            if (!DoPayClient::matchesOrder($data, $merchant, $return['orderid'], $params['amount'])) {
                throw new \RuntimeException('DoPay order response does not match the request');
            }
            $this->saveUpstream($return['orderid'], $data['orderNo']);
            $pix = $this->pixCode($upstream);
            $site = trim((string)$return['unlockdomain']) !== ''
                ? rtrim(trim($return['unlockdomain']), '/') . '/' : $this->_site;
            $payurl = $site . 'PayPage/Index.html?sid=' . rawurlencode($return['orderid'])
                . '&datetime=' . rawurlencode($return['datetime'])
                . '&amount=' . rawurlencode($return['amount'])
                . '&qrcode=' . rawurlencode($pix);
            $output = array(
                'status' => 'success',
                'H5_url' => $payurl,
                'QRcode' => $pix,
                'pay_orderid' => $external,
                'out_trade_id' => $return['orderid'],
                'amount' => $params['amount'],
                'datetime' => date('Y-m-d'),
            );
        } catch (\Exception $e) {
            $output = array('status' => 'error', 'msg' => $e->getMessage());
            log_place_order($this->code, $return['orderid'] . '----提交异常', $e->getMessage());
        }
        log_place_order($this->code, $return['orderid'] . '----返回', json_encode($upstream, JSON_UNESCAPED_UNICODE));
        try {
            if (function_exists('logApiAddReceipt')) {
                logApiAddReceipt('订单提交上游DoPay', __METHOD__, $return['orderid'], $external, $url,
                    $params, $output, (int)((microtime(true) - $start) * 1000), '0', '1', '2');
            }
        } catch (\Exception $e) {
            // 记录日志失败不改变上游已确认的结果。
        }
        header('Content-Type: application/json;charset=utf-8');
        echo json_encode($output, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function merchantId($value)
    {
        $text = trim((string)$value);
        if (!preg_match('/^[1-9][0-9]*$/D', $text) || (int)$text <= 0 || (string)(int)$text !== $text) {
            throw new \InvalidArgumentException('DoPay merchant ID must be a positive integer');
        }
        return (int)$text;
    }

    private function pixCode(array $response)
    {
        $candidates = array(
            isset($response['credential']['pix']) ? $response['credential']['pix'] : null,
            isset($response['data']['credential']['pix']) ? $response['data']['credential']['pix'] : null,
            isset($response['data']['qrcode']) ? $response['data']['qrcode'] : null,
        );
        foreach ($candidates as $pix) {
            if (is_string($pix) && trim($pix) !== '') {
                return $pix;
            }
        }
        throw new \RuntimeException('DoPay order response is missing PIX code');
    }

    private function orderTable($orderid)
    {
        if (!is_string($orderid)
            || !preg_match('/^(\d{4})(\d{2})(\d{2})[A-Za-z0-9_-]+$/D', $orderid, $date)
            || !checkdate((int)$date[2], (int)$date[3], (int)$date[1])) {
            throw new \InvalidArgumentException('Invalid DoPay order id');
        }
        return D('Order')->getRealTableName(substr($orderid, 0, 8));
    }

    private function collectionOrder($orderid)
    {
        return D('Order')->table($this->orderTable($orderid))
            ->where(array('pay_orderid' => $orderid, 'pay_tongdao' => $this->code))->find();
    }

    private function saveUpstream($orderid, $upstream)
    {
        return D('Order')->table($this->orderTable($orderid))
            ->where(array('pay_orderid' => $orderid, 'pay_tongdao' => $this->code))
            ->save(array('three_orderid' => $upstream));
    }

    public function notifyurl()
    {
        $body = file_get_contents('php://input');
        $signature = isset($_SERVER['HTTP_SIGNATURE']) ? $_SERVER['HTTP_SIGNATURE'] : '';
        echo $this->handleNotify($body, $signature);
    }

    protected function handleNotify($body, $signature)
    {
        $payload = json_decode($body, true);
        if (!is_array($payload) || !isset($payload['mchOrderNo']) || !is_string($payload['mchOrderNo'])) {
            return 'fail';
        }
        try {
            $order = $this->collectionOrder($payload['mchOrderNo']);
            if (!$order || !$this->verifyIpWhitelist($order['channel_id'], $order['pay_orderid'])
                || !DoPayClient::verify($body, $signature, $this->platformPublicKey)
                || !DoPayClient::matchesOrder($payload, $order['memberid'], $order['pay_orderid'], $order['pay_amount'])
                || (!empty($order['three_orderid']) && $order['three_orderid'] !== $payload['orderNo'])
                || !isset($payload['status'])
                || !in_array($payload['status'], array('CREATED', 'PAYING', 'PAID', 'FAILED'), true)) {
                return 'fail';
            }
            if ($payload['status'] === 'FAILED' && in_array((int)$order['pay_status'], array(1, 2), true)) {
                // 已入账订单出现相反终态，保留现场供人工核查。
                return 'fail';
            }
            if ($payload['status'] === 'PAID' && (int)$order['pay_status'] === 0) {
                $this->saveUpstream($order['pay_orderid'], $payload['orderNo']);
                $this->EditMoney($order['pay_orderid'], $this->code, 0, $payload['orderNo']);
                $updated = $this->collectionOrder($order['pay_orderid']);
                if (!$updated || !in_array((int)$updated['pay_status'], array(1, 2), true)) {
                    return 'fail';
                }
            }
            log_place_order($this->code . '_notifyurl', $order['pay_orderid'], $body);
            if (function_exists('logApiAddNotify')) {
                logApiAddNotify($order['pay_orderid'], 0, $payload, 'success');
            }
            return 'success';
        } catch (\Exception $e) {
            return 'fail';
        }
    }

    private function queryResult($orderid)
    {
        $order = $this->collectionOrder($orderid);
        if (!$order) {
            return null;
        }
        $channel = M('Channel')->where(array('id' => $order['channel_id'], 'code' => $this->code))->find();
        $account = M('channel_account')->where(array('id' => $order['account_id'], 'channel_id' => $order['channel_id']))->find();
        if (!$channel || !$account || (string)$account['mch_id'] !== (string)$order['memberid']) {
            return null;
        }
        $params = array('mchId' => $this->merchantId($order['memberid']), 'mchOrderNo' => $orderid);
        $upstream = (new DoPayClient($this->keyConfig($account)))->request(
            DoPayClient::endpoint($channel['gateway'] ? $channel['gateway'] : $this->gateway, '/in/query'), $params);
        if ($upstream['code'] !== 0
            || !DoPayClient::matchesOrder($upstream['data'], $params['mchId'], $orderid, $order['pay_amount'])
            || (!empty($order['three_orderid']) && $order['three_orderid'] !== $upstream['data']['orderNo'])) {
            return null;
        }
        return $upstream['data'];
    }

    // 查单本身不入账；已支付返回 1，未付/失败返回 false，无法确认返回 null。
    public function queryOrder($orderid, $memberid = '', $key = '')
    {
        try {
            $data = $this->queryResult($orderid);
            if (!$data || !isset($data['status'])
                || !in_array($data['status'], array('CREATED', 'PAYING', 'PAID', 'FAILED'), true)) {
                return null;
            }
            return $data['status'] === 'PAID' ? 1 : false;
        } catch (\Exception $e) {
            return null;
        }
    }

    public function queryPayInfo($orderid, $memberid = '', $appId = '', $key = '')
    {
        try {
            $data = $this->queryResult($orderid);
            return isset($data['userinfo']) && is_array($data['userinfo']) ? $data['userinfo'] : false;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function callbackurl()
    {
        try {
            $order = $this->collectionOrder(I('get.orderid', ''));
        } catch (\Exception $e) {
            $order = false;
        }
        if (!$order || !in_array((int)$order['pay_status'], array(1, 2), true)) {
            $this->showmessage('Payment is awaiting confirmation');
            return;
        }
        $merchant = M('Member')->where(array('id' => (int)$order['pay_memberid'] - 10000))->find();
        if (!$merchant || empty($merchant['apikey'])) {
            $this->showmessage('Merchant unavailable');
            return;
        }
        $result = array('memberid' => $order['pay_memberid'], 'orderid' => $order['out_trade_id'],
            'transaction_id' => $order['pay_orderid'], 'amount' => $order['pay_amount'],
            'datetime' => date('YmdHis', $order['pay_successdate']), 'returncode' => '00');
        $result['sign'] = $this->createSign($merchant['apikey'], $result);
        $result['attach'] = $order['attach'];
        foreach ($result as &$value) {
            $value = htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
        }
        unset($value);
        $this->setHtml(htmlspecialchars($order['pay_callbackurl'], ENT_QUOTES, 'UTF-8'), $result);
    }

    private function keyConfig(array $config)
    {
        $config['public_key'] = $this->platformPublicKey;
        $config['private_key'] = $this->merchantPrivateKey;
        return $config;
    }
}
