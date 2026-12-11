<?php
namespace Payment\Controller;

require_once dirname(__DIR__, 4) . '/shared/DoPayClient.php';
use R97\Payment\DoPayClient;

/** DoPay 巴西 BRL/PIX 代付通道。 */
class DoPayDFController extends PaymentController
{
    private $code = 'DoPayDF';

    /** DoPay platform public key: paste the Base64 body or the full PEM. */
    private $platformPublicKey = '-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAzB8BrCIgyhv7cPFRLE+3
flZ0zI6yYpk6y2wLkVzZyfUsZ4zlMJEf/3yrbKivRTM2Jqsp/GPy7BVKjA/bB0WC
3WvXG5Quf9z/6fx32+pcv0VPBVHK7FlNio5qTV2KJ7Crf1DPYMbvQ3PN+08MijvE
C7jVAtwEFyiSfkiRgHo0vR0O6+4lsYe/cE7+CRD2RqWP5+KDKwauR6kKuth/1qCP
qUL7xa0nxJLGEIzgqYem8xuHnBlGYIsMH2WFwfzDu3hOZpvrHonyuedbNCVxfFUm
MuB6cnxGqgKGvaXPESvwyKUbedNNh8XJE85HgzMMXNGgR4ySly85EsSSKRU/oZ22
ywIDAQAB
-----END PUBLIC KEY-----';

    /** Merchant private key: paste the Base64 body or the full PEM. */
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

    public function __construct()
    {
        parent::__construct();
    }

    public function PaymentExec($data, $config)
    {
        try {
            $types = array('CPF' => 'PIX_CPF', 'PHONE' => 'PIX_PHONE', 'EMAIL' => 'PIX_EMAIL', 'EVP' => 'PIX_EVP');
            $type = isset($data['type']) ? strtoupper(trim((string) $data['type'])) : '';
            if (!isset($types[$type])) {
                throw new \InvalidArgumentException('DoPay supports CPF, PHONE, EMAIL and EVP');
            }
            if (empty($data['orderid']) || !isset($data['money'], $data['banknumber'], $data['bankfullname'])
                || trim((string) $data['banknumber']) === '' || trim((string) $data['bankfullname']) === '') {
                throw new \InvalidArgumentException('DoPay order/account information is missing');
            }
            $native = array(
                'mchId' => $this->merchantId($config),
                'mchOrderNo' => (string) $data['orderid'],
                'amount' => DoPayClient::amount($data['money']),
                'notifyUrl' => 'https://' . C('NOTIFY_DOMAIN') . '/Payment_' . $this->code . '_notifyurl.html',
                'accountType' => $types[$type],
                'accountNo' => (string) $data['banknumber'],
                'accountName' => (string) $data['bankfullname'],
            );
            $extension = isset($data['extends']) ? $data['extends'] : null;
            $extra = is_array($extension) ? $extension : (is_string($extension) ? json_decode($extension, true) : null);
            // The platform's default request filter HTML-escapes JSON quotes before persisting extends.
            if (!is_array($extra) && is_string($extension)) {
                $extra = json_decode(htmlspecialchars_decode($extension, ENT_QUOTES), true);
            }
            if (!empty($data['cpf']) && is_scalar($data['cpf'])) {
                $native['cpf'] = (string) $data['cpf'];
            } elseif (is_array($extra) && !empty($extra['cpf']) && is_scalar($extra['cpf'])) {
                $native['cpf'] = (string) $extra['cpf'];
            } elseif ($type === 'CPF') {
                $native['cpf'] = (string) $data['banknumber'];
            }
            if (isset($data['extends']) && $data['extends'] !== '') {
                $native['extend'] = is_array($extension)
                    ? json_encode($extension, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : (string) $extension;
            }
            $url = DoPayClient::endpoint(isset($config['exec_gateway']) ? $config['exec_gateway'] : '', '/out/submit');
            $client = new DoPayClient($this->keyConfig($config));
        } catch (\Exception $e) {
            return array('status' => 3, 'msg' => $e->getMessage());
        }

        $begin = microtime(true);
        $this->writeLog('', $data['orderid'] . '----提交', array('url' => $url, 'payload' => $native));
        try {
            $result = $client->request($url, $native);
            $this->writeLog('', $data['orderid'] . '----返回', $result);
            $this->paymentLog($data, $url, $native, $result, $begin);
            if ($result['code'] !== 0) {
                return array('status' => 3, 'msg' => $this->responseMessage($result, 'DoPay rejected the order'));
            }
            if (!DoPayClient::matchesOrder($result['data'], $native['mchId'], $data['orderid'], $data['money'])) {
                throw new \RuntimeException('DoPay order response does not match the submitted order');
            }
            $this->saveUpstreamOrder($data['orderid'], $result['data']['orderNo']);
            return array('status' => 1, 'msg' => '申请正常');
        } catch (\Exception $e) {
            $this->writeLog('', $data['orderid'] . '----提交结果待确认', $e->getMessage());
            // An unverified response or timeout may follow a successful transfer.
            return array('status' => 1, 'msg' => 'DoPay结果待确认，请使用原订单号查单，禁止重复出款');
        }
    }

    public function PaymentQuery($data, $config)
    {
        try {
            $url = DoPayClient::endpoint($this->gateway($config, 'query_gateway'), '/out/query');
            $native = array('mchId' => $this->merchantId($config), 'mchOrderNo' => (string) $data['orderid']);
            $this->writeLog('_PaymentQuery', $data['orderid'] . '----提交', array('url' => $url, 'payload' => $native));
            $result = (new DoPayClient($this->keyConfig($config)))->request($url, $native);
            $this->writeLog('_PaymentQuery', $data['orderid'] . '----返回', $result);
            if ($result['code'] !== 0) {
                return array('status' => 7, 'msg' => $this->responseMessage($result, 'DoPay query failed'));
            }
            if (!DoPayClient::matchesOrder($result['data'], $native['mchId'], $data['orderid'], $data['money'])
                || !$this->sameUpstreamOrder($result['data'], $data)) {
                throw new \RuntimeException('DoPay query response does not match the order');
            }
            $status = DoPayClient::payoutStatus(isset($result['data']['status']) ? $result['data']['status'] : null);
            if ($status === 7) {
                throw new \RuntimeException('DoPay returned an unknown payout status');
            }
            $this->saveUpstreamOrder($data['orderid'], $result['data']['orderNo']);
            $messages = array(1 => '处理中', 2 => '代付成功', 3 => '代付失败');
            if ($status === 3) {
                $messages[3] = $this->failureMessage($result['data']);
            }
            return array('status' => $status, 'msg' => $messages[$status],
                'remark' => isset($result['data']['message']) ? (string) $result['data']['message'] : '');
        } catch (\Exception $e) {
            $this->writeLog('_PaymentQuery', isset($data['orderid']) ? $data['orderid'] : '', $e->getMessage());
            return array('status' => 7, 'msg' => 'DoPay查询失败或响应不可信，请核实原订单');
        }
    }

    public function notifyurl()
    {
        echo $this->handleNotify(file_get_contents('php://input'),
            isset($_SERVER['HTTP_SIGNATURE']) ? $_SERVER['HTTP_SIGNATURE'] : '');
    }

    protected function handleNotify($body, $signature)
    {
        $payload = json_decode($body, true);
        $orderid = is_array($payload) && isset($payload['mchOrderNo']) && is_string($payload['mchOrderNo'])
            ? $payload['mchOrderNo'] : '';
        try {
            $table = $this->orderTable($orderid);
            $model = D('Wttklist');
            $where = array('orderid' => $orderid, 'code' => $this->code);
            $order = $model->table($table)->where($where)->find();
            if (!$order) { throw new \RuntimeException('DoPay payout order not found'); }
            $config = M('pay_for_another')->where(array('id' => $order['df_id'], 'code' => $this->code))->find();
            if (!$config || $this->verifyCallbackIp($config) !== true) {
                throw new \RuntimeException('DoPay channel or IP verification failed');
            }
            $keys = $this->keyConfig($config, false);
            if (!DoPayClient::verify($body, $signature, $keys['public_key'])) {
                throw new \RuntimeException('DoPay callback signature verification failed');
            }
            if (!DoPayClient::matchesOrder($payload, $this->merchantId($config), $orderid, $order['money'])
                || !$this->sameUpstreamOrder($payload, $order)) {
                throw new \RuntimeException('DoPay callback order identity mismatch');
            }
            $state = DoPayClient::payoutStatus(isset($payload['status']) ? $payload['status'] : null);
            if ($state === 7) { throw new \RuntimeException('Unknown DoPay callback status'); }
            if (($state === 3 && in_array((int) $order['status'], array(2, 3), true))
                || ($state === 2 && in_array((int) $order['status'], array(4, 5, 6), true))) {
                throw new \RuntimeException('DoPay callback conflicts with local terminal status');
            }
            if (in_array((int) $order['status'], array(0, 1), true) && in_array($state, array(2, 3), true)) {
                $this->saveUpstreamOrder($orderid, $payload['orderNo']);
                $memo = $state === 2 ? '代付成功' : $this->failureMessage($payload);
                $this->changeStatus($order['id'], $state, array('memo' => $memo), $table);
                // Base changeStatus returns void; only acknowledge after the terminal state persists.
                $current = $model->table($table)->where($where)->find();
                if (!$current || (int) $current['status'] !== ($state === 2 ? 2 : 4)) {
                    throw new \RuntimeException('DoPay callback state was not saved');
                }
            }
            return $this->notifyResult($orderid, $payload, 'success', 'success');
        } catch (\Exception $e) {
            return $this->notifyResult($orderid, $payload, $e->getMessage(), 'fail');
        }
    }

    public function queryBalance2($config)
    {
        try {
            $url = DoPayClient::endpoint($this->gateway($config, 'serverreturn'), '/amount/query');
            $native = array('mchId' => $this->merchantId($config), 'timestamp' => time());
            $this->writeLog('_queryBalance', '提交', array('url' => $url, 'payload' => $native));
            $result = (new DoPayClient($this->keyConfig($config)))->request($url, $native);
            $this->writeLog('_queryBalance', '返回', $result);
            if ($result['code'] !== 0 || !isset($result['data']['mchId'], $result['data']['amount'],
                $result['data']['available'], $result['data']['frozen'])
                || !is_int($result['data']['mchId']) || $result['data']['mchId'] !== $native['mchId']) {
                throw new \RuntimeException('DoPay balance response is invalid');
            }
            return array('resultCode' => '0', 'balance' => $this->balanceAmount($result['data']['available']),
                'amount' => $this->balanceAmount($result['data']['amount']),
                'frozen' => $this->balanceAmount($result['data']['frozen']));
        } catch (\Exception $e) {
            $this->writeLog('_queryBalance', '查询失败', $e->getMessage());
            return array('resultCode' => '1', 'msg' => 'DoPay余额查询失败');
        }
    }

    public function queryBalance()
    {
        if (!IS_AJAX) { return; }
        $config = M('pay_for_another')->where(array('id' => I('post.id', 0, 'intval'), 'code' => $this->code))->find();
        if (!$config) { $this->ajaxReturn(array('status' => 0, 'msg' => 'DoPay通道不存在')); return; }
        $result = $this->queryBalance2($config);
        if ($result['resultCode'] !== '0') {
            $this->ajaxReturn(array('status' => 0, 'msg' => $result['msg'])); return;
        }
        $html = '<style type="text/css">'
            . 'table.hovertable {width:200px;font-family:verdana,arial,sans-serif;font-size:11px;'
            . 'color:#333333;border-width:1px;border-color:#999999;border-collapse:collapse;}'
            . 'table.hovertable th {background-color:#c3dde0;border-width:1px;padding:8px;'
            . 'border-style:solid;border-color:#a9c6c9;}'
            . 'table.hovertable tr {background-color:#f5f5f5;}'
            . 'table.hovertable td {border-width:1px;padding:8px;border-style:solid;border-color:#a9c6c9;}'
            . 'table.hovertable tr:hover td {background-color:#009688;}'
            . '</style><table class="hovertable"><tr><th>说明</th><th>值</th></tr>';
        foreach (array('amount' => '总余额', 'balance' => '可用余额', 'frozen' => '冻结金额') as $key => $label) {
            $html .= '<tr><td>' . $label . '</td><td><b>'
                . htmlspecialchars($result[$key], ENT_QUOTES, 'UTF-8') . '</b></td></tr>';
        }
        $this->ajaxReturn(array('status' => 1, 'msg' => '成功', 'data' => $html . '</table>'));
    }

    public function PaymentProof($data, $config)
    {
        try {
            $url = DoPayClient::endpoint($this->gateway($config, 'query_gateway'), '/proof/query');
            $result = (new DoPayClient($this->keyConfig($config)))->request($url, array(
                'mchId' => $this->merchantId($config), 'mchOrderNo' => (string) $data['orderid']));
            if ($result['code'] === 0 && isset($result['data']['url']) && is_string($result['data']['url'])
                && preg_match('~^https://~i', $result['data']['url'])) {
                return array('status' => 1, 'url' => $result['data']['url'], 'msg' => '成功');
            }
        } catch (\Exception $e) {
            $this->writeLog('_PaymentProof', isset($data['orderid']) ? $data['orderid'] : '', $e->getMessage());
        }
        return array('status' => 0, 'msg' => 'DoPay付款凭证暂不可用');
    }

    private function verifyCallbackIp($config)
    {
        $clientIp = isset($_SERVER['REMOTE_ADDR']) ? trim((string) $_SERVER['REMOTE_ADDR']) : '';
        $allowed = isset($config['notifyip']) ? trim((string) $config['notifyip']) : '';
        if (!filter_var($clientIp, FILTER_VALIDATE_IP) || $allowed === '') {
            return false;
        }
        foreach (explode(',', $allowed) as $ip) {
            if (trim($ip) === $clientIp) {
                return true;
            }
        }
        return false;
    }

    private function keyConfig($config, $withPrivate = true)
    {
        $config['public_key'] = $this->platformPublicKey;
        if ($withPrivate) {
            $config['private_key'] = $this->merchantPrivateKey;
        }
        return $config;
    }

    private function merchantId($config)
    {
        $id = isset($config['mch_id']) ? trim((string) $config['mch_id']) : '';
        if (!preg_match('/^[0-9]+$/D', $id) || (int) $id <= 0) {
            throw new \InvalidArgumentException('DoPay mch_id must be a positive integer');
        }
        return (int) $id;
    }

    private function gateway($config, $key)
    {
        return isset($config[$key]) && trim((string) $config[$key]) !== ''
            ? $config[$key] : (isset($config['exec_gateway']) ? $config['exec_gateway'] : '');
    }

    private function orderTable($orderid)
    {
        if (!is_string($orderid) || !preg_match('/^[A-Za-z](\d{4})(\d{2})(\d{2})[A-Za-z0-9_-]+$/D', $orderid, $match)
            || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            throw new \InvalidArgumentException('Invalid DoPay payout order id');
        }
        return D('Wttklist')->getRealTableName($match[1] . $match[2] . $match[3]);
    }

    private function saveUpstreamOrder($orderid, $upstream)
    {
        return D('Wttklist')->table($this->orderTable($orderid))->where(array(
            'orderid' => $orderid, 'code' => $this->code))->save(array('three_orderid' => (string) $upstream));
    }

    private function sameUpstreamOrder($payload, $order)
    {
        return isset($payload['orderNo']) && is_string($payload['orderNo']) && $payload['orderNo'] !== ''
            && (empty($order['three_orderid']) || $payload['orderNo'] === (string) $order['three_orderid']);
    }

    private function responseMessage($result, $fallback)
    {
        return isset($result['message']) && is_string($result['message']) && $result['message'] !== ''
            ? $result['message'] : $fallback;
    }

    private function failureMessage(array $payload)
    {
        foreach (array('failReason', 'failureReason', 'errorMessage', 'errorMsg', 'message',
            'reason', 'remark', 'fail_reason', 'failure_reason', 'error_message', 'error_msg') as $field) {
            if (!isset($payload[$field]) || !is_string($payload[$field])) {
                continue;
            }
            $reason = trim($payload[$field]);
            if ($reason !== '' && $reason !== '代付失败') {
                return '代付失败：' . $reason;
            }
        }
        return '代付失败';
    }

    private function balanceAmount($value)
    {
        if ((!is_string($value) && !is_int($value) && !is_float($value))
            || !preg_match('/^([0-9]+)(?:\.([0-9]{1,2})0*)?$/D', (string) $value, $match)) {
            throw new \InvalidArgumentException('Invalid DoPay balance amount');
        }
        $integer = ltrim($match[1], '0');
        return ($integer === '' ? '0' : $integer) . '.' . str_pad(isset($match[2]) ? $match[2] : '', 2, '0');
    }

    private function writeLog($suffix, $label, $value)
    {
        log_place_order($this->code . $suffix, $label, is_string($value) ? $value
            : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function paymentLog($data, $url, $native, $result, $begin)
    {
        try {
            if (function_exists('logApiAddPayment')) {
                logApiAddPayment('订单提交上游DoPay', __METHOD__, $data['orderid'],
                    isset($data['out_trade_no']) ? $data['out_trade_no'] : '', $url, $native, $result,
                    (int) ((microtime(true) - $begin) * 1000), '0', '1', '2');
            }
        } catch (\Exception $e) {
            $this->writeLog('', $data['orderid'] . '----API日志异常', $e->getMessage());
        }
    }

    private function notifyResult($orderid, $payload, $message, $result)
    {
        $this->writeLog('_notifyurl', $orderid . '----' . $message, $payload);
        try {
            if (function_exists('logApiAddNotify')) {
                logApiAddNotify($orderid, 1, is_array($payload) ? $payload : array(), $message);
            }
        } catch (\Exception $e) {
            $this->writeLog('_notifyurl', $orderid . '----API日志异常', $e->getMessage());
        }
        return $result;
    }
}
