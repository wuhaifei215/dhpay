<?php

namespace Pay\Controller;

class AtmPayBrlController extends PayController
{
    private const QUERY_PATH = '/exposed/v1/query/deposit';
    private const BALANCE_PATH = '/exposed/v1/query/balance';
    private $code = 'AtmPayBrl';
    private $requestBody = '';

    public function __construct()
    {
        parent::__construct();
    }

    // 巴西 PIX 代收，姓名、手机号和邮箱按格式随机生成。
    public function Pay($array)
    {
        $orderid = I('request.pay_orderid', '');
        $order = $this->orderadd([
            'code' => $this->code,
            'title' => 'BR-AtmPay-PIX',
            'exchange' => 1,
            'gateway' => '',
            'orderid' => '',
            'out_trade_id' => $orderid,
            'channel' => $array,
            'body' => I('request.pay_productname', ''),
        ]);
        if (($order['status'] ?? '') === 'error') {
            $this->showmessage($order['errorcontent']);
            return;
        }

        $cpf = $this->payerCpf(I('request.pay_extends', ''), I('request.pay_attach', ''));
        $amount = $this->toMinorAmount($order['amount'] ?? null);
        $appId = $this->appId($order['appid'] ?? null);
        $secret = $order['signkey'] ?? null;
        $gateway = $this->endpoint($order['gateway'] ?? '');
        $site = !empty($order['unlockdomain']) ? rtrim($order['unlockdomain'], '/') . '/' : $this->_site;
        $notifyUrl = $site . 'Pay_' . $this->code . '_notifyurl.html';
        if ($amount === '' || $amount === '0' || !$this->validOrderNo($order['orderid'] ?? null)) {
            log_place_order($this->code, $order['orderid'] . '----提交异常', '代收金额或订单号格式错误');
            $this->showmessage('代收金额或订单号格式错误，金额须大于零且最多两位小数');
            return;
        }
        if ($cpf === null) {
            log_place_order($this->code, $order['orderid'] . '----提交异常', 'CPF 格式错误');
            $this->showmessage('CPF 如填写须为11位数字');
            return;
        }
        if ($appId === null || !is_string($secret) || $secret === '' || $gateway === ''
            || !$this->validHttpUrl($notifyUrl) || parse_url($notifyUrl, PHP_URL_FRAGMENT) !== null) {
            log_place_order($this->code, $order['orderid'] . '----提交异常', 'AtmPay 代收配置不完整');
            $this->showmessage('AtmPay 代收配置不完整');
            return;
        }

        // 这三个字段直接随机生成，不读取商户提交的姓名、手机号或邮箱。
        $firstNames = ['Lucas', 'Gabriel', 'Bruno', 'Rafael', 'Marcos', 'Felipe', 'Joao', 'Pedro'];
        $lastNames = ['Silva', 'Santos', 'Oliveira', 'Souza', 'Pereira', 'Costa', 'Almeida', 'Ribeiro'];
        $areaCodes = ['11', '21', '31', '41', '51', '61', '71', '81', '85'];
        $native = array(
            'appId' => $appId,
            'orderNo' => $order['orderid'],
            'amount' => $amount,
            'notifyUrl' => $notifyUrl,
            'name' => $firstNames[random_int(0, count($firstNames) - 1)] . ' ' . $lastNames[random_int(0, count($lastNames) - 1)],
            'phone' => '55' . $areaCodes[random_int(0, count($areaCodes) - 1)] . '9' . (string)random_int(10000000, 99999999),
            'email' => 'br' . bin2hex(random_bytes(8)) . '@example.com',
            'minLevel' => '3',
            'timestamp' => $this->timestamp(),
        );
        if ($cpf !== '') {
            $native['cpf'] = $cpf;
        }
        $native['sign'] = $this->sign($native, $secret);
        log_place_order($this->code, $order['orderid'] . '----网关配置', (string)$order['gateway']);
        log_place_order($this->code, $order['orderid'] . '----提交', json_encode($native, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        log_place_order($this->code, $order['orderid'] . '----提交地址', $gateway);
        $beginTime = microtime(true);
        $http = $this->postJson($gateway, $native);
        log_place_order($this->code, $order['orderid'] . '----返回', $http['body']);
        $response = json_decode($http['body'], true);
        $result = $this->buildPayResult($response, $http, $orderid, $order, $site);
        if (($result['out_trade_id'] ?? null) === $order['orderid']) {
            try {
                if (!$this->rememberUpstreamOrder($order['orderid'], $response['data']['sysOrderNo'])) {
                    $result = ['status' => 'error', 'msg' => '上游订单已受理，平台单号保存待确认，请使用原订单号查单确认',
                        'pay_orderid' => $orderid, 'out_trade_id' => $order['orderid']];
                }
            } catch (\Throwable $exception) {
                $result = ['status' => 'error', 'msg' => '上游订单已受理，平台单号保存待确认，请使用原订单号查单确认',
                    'pay_orderid' => $orderid, 'out_trade_id' => $order['orderid']];
            }
        }

        if ($result['status'] !== 'success') {
            log_place_order($this->code, $order['orderid'] . '----提交异常', (string)($result['msg'] ?? '下单失败'));
        }
        log_place_order($this->code, $order['orderid'] . '----返回状态',
            json_encode(['http' => $http['http'], 'error' => $http['error']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        try {
            if (function_exists('logApiAddReceipt')) {
                logApiAddReceipt('订单提交上游' . $this->code, __METHOD__, $order['orderid'], $order['out_trade_id'],
                    $gateway, $native, $http['body'], (int)((microtime(true) - $beginTime) * 1000), '0', '1', '2');
            }
        } catch (\Throwable $exception) {
            log_place_order($this->code, $order['orderid'] . '----日志异常', '上游请求日志保存失败');
        }

        if (isset($array['userid']) && (int)$array['userid'] === 2 && $result['status'] === 'success' && $result['H5_url'] !== '') {
            header('Location: ' . $result['H5_url']);
        } else {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    // 通知重试可能持续数日，只检查毫秒时间戳格式，不以请求五分钟有效期拒绝重试。
    public function notifyurl()
    {
        $payload = $this->readRequestData();
        $orderid = is_string($payload['orderNo'] ?? null) ? $payload['orderNo'] : '';
        $message = '回调未完成';
        try {
            $order = $this->findOrder($orderid);
            if (!$order) {
                $message = '本地订单不存在或通道不匹配';
            } elseif (!$this->verifyIpWhitelist($order['channel_id'], $orderid)) {
                $message = '回调IP校验失败';
            } elseif (!$this->verifySign($payload, $order['key'] ?? null)) {
                $message = '回调验签失败';
            } elseif (!is_string($payload['sysOrderNo'] ?? null) || $payload['sysOrderNo'] === ''
                || !is_string($payload['timestamp'] ?? null) || !preg_match('/\A[0-9]{13}\z/', $payload['timestamp'])
                || !in_array($payload['status'] ?? null, ['1', '2', '3'], true)
                || $this->fromMinorAmount($payload['amount'] ?? null) === ''
                || $this->canonicalMinor($payload['amount']) !== $this->toMinorAmount($order['pay_amount'] ?? null)
                || (isset($payload['appId']) && $payload['appId'] !== $this->appId($order['account'] ?? null))
                || (!$this->rememberUpstreamOrder($orderid, $payload['sysOrderNo']))) {
                $message = '回调订单、金额或平台单号不匹配';
            } elseif ($payload['status'] !== '2') {
                $message = 'SUCCESS';
            } elseif (in_array((string)$order['pay_status'], ['1', '2'], true)) {
                $message = 'SUCCESS';
            } else {
                $this->EditMoney($orderid, $this->code, 0, $payload['sysOrderNo']);
                $latest = $this->findOrder($orderid);
                $message = $latest && in_array((string)$latest['pay_status'], ['1', '2'], true)
                    ? 'SUCCESS' : '本地订单入账未完成';
            }
        } catch (\Throwable $exception) {
            $message = '本地订单处理异常，等待回调重试';
        }
        $logOrderid = $this->validOrderNo($orderid) ? $orderid : '';
        log_place_order($this->code . '_notifyurl', $logOrderid . '----回调', $this->requestBody);
        log_place_order($this->code . '_notifyurl', $logOrderid . '----处理结果', $message);
        try {
            if (function_exists('logApiAddNotify')) {
                logApiAddNotify($logOrderid, 0, $payload, $message === 'SUCCESS' ? 'success' : $message);
            }
        } catch (\Throwable $exception) {
            log_place_order($this->code . '_notifyurl', $logOrderid, '回调日志保存失败');
        }
        http_response_code(200);
        header('Content-Type: text/plain; charset=utf-8');
        echo $message === 'SUCCESS' ? 'SUCCESS' : 'fail';
    }

    // 余额入口按有效子账号加载 appId 和密钥，避免使用不属于当前通道的账号。
    public function queryBalance()
    {
        if (!IS_AJAX) {
            return;
        }
        isLogin();
        $accountId = I('post.id', 0, 'intval');
        $account = $accountId > 0 ? M('ChannelAccount')->where(['id' => $accountId, 'status' => 1])->find() : [];
        if (!$account) {
            $this->ajaxReturn(['status' => 0, 'msg' => '有效代收通道账号不存在']);
            return;
        }
        $config = M('Channel')->where(['id' => $account['channel_id'], 'code' => $this->code, 'status' => 1])->find();
        if (!$config) {
            $this->ajaxReturn(['status' => 0, 'msg' => '代收账号不属于当前有效通道']);
            return;
        }
        $config['appid'] = $account['appid'];
        $config['signkey'] = $account['signkey'];
        $result = $this->queryBalance2($config);
        if ($result['resultCode'] !== '0') {
            $this->ajaxReturn(['status' => 0, 'msg' => $result['msg']]);
            return;
        }
        $balance = htmlspecialchars($result['balance'], ENT_QUOTES, 'UTF-8');
        $unsettled = htmlspecialchars($result['unsettledAmount'], ENT_QUOTES, 'UTF-8');
        $frozen = htmlspecialchars($result['freezeBalance'], ENT_QUOTES, 'UTF-8');
        $html = <<<HTML
<table class="hovertable">
    <tr><th>说明</th><th>值</th></tr>
    <tr><td>可用余额</td><td>$balance BRL</td></tr>
    <tr><td>待结算金额</td><td>$unsettled BRL</td></tr>
    <tr><td>冻结金额</td><td>$frozen BRL</td></tr>
</table>
HTML;
        $this->ajaxReturn(['status' => 1, 'msg' => '成功', 'data' => $html]);
    }

    public function queryBalance2($config)
    {
        if ($this->isDirectAction(__FUNCTION__)) {
            return ['resultCode' => '1', 'msg' => '请通过后台余额入口查询'];
        }
        $appId = $this->appId($config['appid'] ?? null);
        $secret = $config['signkey'] ?? null;
        $gateway = $this->endpoint($config['gateway'] ?? $config['serverreturn'] ?? '', self::BALANCE_PATH);
        if ($appId === null || !is_string($secret) || $secret === '' || $gateway === '') {
            return ['resultCode' => '1', 'msg' => 'AtmPay 余额配置不完整'];
        }
        $request = ['appId' => $appId, 'timestamp' => $this->timestamp()];
        $request['sign'] = $this->sign($request, $secret);
        log_place_order($this->code . '_queryBalance', '余额查询----提交',
            json_encode($request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        log_place_order($this->code . '_queryBalance', '余额查询----提交地址', $gateway);
        $http = $this->postJson($gateway, $request);
        log_place_order($this->code . '_queryBalance', '余额查询----返回', $http['body']);
        $response = json_decode($http['body'], true);
        log_place_order($this->code . '_queryBalance', '余额查询----返回状态',
            json_encode(['http' => $http['http'], 'error' => $http['error']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if ($http['error'] !== '' || $http['http'] !== 200 || !is_array($response)) {
            return ['resultCode' => '1', 'msg' => '余额查询响应异常'];
        }
        if (($response['code'] ?? null) !== 1) {
            return ['resultCode' => '1', 'msg' => is_string($response['msg'] ?? null) ? $response['msg'] : '余额查询失败'];
        }
        $data = $response['data'] ?? null;
        if (!is_array($data) || !$this->validResponseSignature($response, $secret)
            || (isset($data['appId']) && $data['appId'] !== $appId)) {
            return ['resultCode' => '1', 'msg' => '余额响应校验失败'];
        }
        $available = $this->fromMinorAmount($data['availableBalance'] ?? null);
        $unsettled = $this->fromMinorAmount($data['unsettledAmount'] ?? null);
        $frozen = $this->fromMinorAmount($data['frozenAmount'] ?? null);
        if ($available === '' || $unsettled === '' || $frozen === '') {
            return ['resultCode' => '1', 'msg' => '余额金额格式无效'];
        }
        return ['resultCode' => '0', 'balance' => $available, 'freezeBalance' => $frozen,
            'unsettledAmount' => $unsettled, 'currency' => 'BRL'];
    }

    // 仅供现有补单流程确认成功，不直接在查单入口入账。
    public function queryOrder($orderid, $memberid, $key)
    {
        $order = $this->findOrder($orderid);
        if (!$order) {
            return '本地订单不存在或通道不匹配';
        }
        $channel = M('Channel')->where(['id' => $order['channel_id'], 'code' => $this->code])->find();
        $gateway = $this->endpoint($channel['gateway'] ?? '', self::QUERY_PATH);
        $appId = $this->appId($order['account'] ?? null);
        $secret = $order['key'] ?? null;
        if ($appId === null || !is_string($secret) || $secret === '' || $gateway === '') {
            return 'AtmPay 查单配置不完整';
        }
        $request = ['appId' => $appId, 'orderNo' => $orderid, 'timestamp' => $this->timestamp()];
        $request['sign'] = $this->sign($request, $secret);
        log_place_order($this->code . '_queryOrder', $orderid . '----提交',
            json_encode($request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        log_place_order($this->code . '_queryOrder', $orderid . '----提交地址', $gateway);
        $http = $this->postJson($gateway, $request);
        log_place_order($this->code . '_queryOrder', $orderid . '----返回', $http['body']);
        $response = json_decode($http['body'], true);
        log_place_order($this->code . '_queryOrder', $orderid . '----返回状态',
            json_encode(['http' => $http['http'], 'error' => $http['error']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if ($http['error'] !== '' || $http['http'] !== 200 || !is_array($response)) {
            return '查单响应异常，请使用原订单号确认';
        }
        if (($response['code'] ?? null) !== 1) {
            return is_string($response['msg'] ?? null) ? $response['msg'] : '查单失败';
        }
        $data = $response['data'] ?? null;
        if (!is_array($data) || !$this->validResponseSignature($response, $secret)
            || ($data['appId'] ?? null) !== $appId || ($data['orderNo'] ?? null) !== $orderid
            || !is_string($data['sysOrderNo'] ?? null) || $data['sysOrderNo'] === ''
            || !in_array($data['status'] ?? null, ['1', '2', '3'], true)
            || $this->fromMinorAmount($data['amount'] ?? null) === ''
            || $this->canonicalMinor($data['amount']) !== $this->toMinorAmount($order['pay_amount'] ?? null)
            || (isset($order['three_orderid']) && $order['three_orderid'] !== ''
                && $data['sysOrderNo'] !== (string)$order['three_orderid'])) {
            return '查单响应与本地订单不一致或验签失败';
        }
        return $data['status'] === '2' ? 1 : ($data['status'] === '3' ? '上游订单支付失败' : '上游订单仍在处理中');
    }

    protected function getClientIp()
    {
        // 反向代理应在 Web 服务器层按可信来源映射真实 IP，不能直接信任请求头。
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '';
    }

    protected function readRequestData()
    {
        $this->requestBody = (string)file_get_contents('php://input');
        $data = json_decode($this->requestBody, true);
        return is_array($data) ? $data : [];
    }

    protected function postJson($url, array $data)
    {
        if ($this->endpoint($url) === '' || !isset($data['sign']) || !preg_match('/\A[0-9a-f]{32}\z/', $data['sign'])) {
            return ['body' => '', 'error' => '请求配置无效', 'http' => 0];
        }
        foreach ($data as $value) {
            if (!is_string($value)) {
                return ['body' => '', 'error' => '请求字段必须为字符串', 'http' => 0];
            }
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return ['body' => '', 'error' => '请求参数编码失败', 'http' => 0];
        }
        $curl = curl_init($url);
        if ($curl === false) {
            return ['body' => '', 'error' => 'HTTP 客户端初始化失败', 'http' => 0];
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8', 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 40,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $body = curl_exec($curl);
        $result = ['body' => $body === false ? '' : $body, 'error' => curl_error($curl),
            'http' => (int)curl_getinfo($curl, CURLINFO_HTTP_CODE)];
        curl_close($curl);
        return $result;
    }

    // ASCII 字段名排序，原始非空字符串签名，字符串 0 也必须参与。
    private function sign(array $data, $key): string
    {
        if (!is_string($key) || $key === '') {
            return '';
        }
        ksort($data, SORT_STRING);
        $parts = [];
        foreach ($data as $name => $value) {
            if (!is_string($name) || !preg_match('/\A[\x21-\x7e]+\z/', $name) || !is_string($value)) {
                return '';
            }
            if ($name !== 'sign' && $value !== '') {
                $parts[] = $name . '=' . $value;
            }
        }
        $parts[] = 'key=' . $key;
        return md5(implode('&', $parts));
    }

    private function verifySign(array $data, $key): bool
    {
        $signature = $data['sign'] ?? null;
        if (!is_string($signature) || !preg_match('/\A[0-9a-f]{32}\z/', $signature)) {
            return false;
        }
        $expected = $this->sign($data, $key);
        return $expected !== '' && hash_equals($expected, $signature);
    }

    // 总说明提及响应签名，具体 schema 未列签名：存在时验证业务 data，缺省时依赖 TLS 和业务校验。
    private function validResponseSignature(array $response, $key): bool
    {
        $data = $response['data'] ?? null;
        if (!is_array($data)) {
            return false;
        }
        if (array_key_exists('sign', $data) && !$this->verifySign($data, $key)) {
            return false;
        }
        if (array_key_exists('sign', $response)) {
            $data['sign'] = $response['sign'];
            if (!$this->verifySign($data, $key)) {
                return false;
            }
        }
        return true;
    }

    private function buildPayResult($response, array $http, $orderid, array $order, $site): array
    {
        if ($http['error'] !== '' || $http['http'] !== 200 || !is_array($response)) {
            return ['status' => 'error', 'msg' => '下单结果待确认，请使用原订单号查单确认'];
        }
        if (($response['code'] ?? null) !== 1) {
            return ['status' => 'error', 'msg' => is_string($response['msg'] ?? null) ? $response['msg'] : '下单未受理'];
        }
        $data = $response['data'] ?? null;
        if (!is_array($data) || !$this->validResponseSignature($response, $order['signkey'])
            || ($data['orderNo'] ?? null) !== $order['orderid']
            || !is_string($data['sysOrderNo'] ?? null) || $data['sysOrderNo'] === ''
            || (array_key_exists('appId', $data) && $data['appId'] !== $this->appId($order['appid'] ?? null))
            || (array_key_exists('amount', $data) && $this->canonicalMinor($data['amount']) !== $this->toMinorAmount($order['amount']))
            || (array_key_exists('payUrl', $data) && !is_string($data['payUrl']))
            || (array_key_exists('payRaw', $data) && !is_string($data['payRaw']))) {
            return ['status' => 'error', 'msg' => '上游订单信息或响应签名异常，请使用原订单号查单确认'];
        }
        $payUrl = $this->validHttpUrl($data['payUrl'] ?? null) ? $data['payUrl'] : '';
        $payRaw = $data['payRaw'] ?? '';
        if ($payRaw !== '') {
            // 与 DoPay 巴西代收一致，优先在本站展示可复制的 PIX 二维码。
            $localPayUrl = $site . 'PayPage/Index.html?sid=' . rawurlencode($order['orderid'])
                . '&datetime=' . rawurlencode($order['datetime'])
                . '&amount=' . rawurlencode($order['amount'])
                . '&qrcode=' . rawurlencode($payRaw);
            if ($this->validHttpUrl($localPayUrl)) {
                $payUrl = $localPayUrl;
            }
        }
        if ($payUrl === '' && $payRaw === '') {
            return ['status' => 'error', 'msg' => '上游订单已受理，支付信息尚未分配，请使用原订单号查单确认',
                'pay_orderid' => $orderid, 'out_trade_id' => $order['orderid']];
        }
        return ['status' => 'success', 'H5_url' => $payUrl, 'QRcode' => $payRaw,
            'pay_orderid' => $orderid, 'out_trade_id' => $order['orderid'],
            'amount' => $this->fromMinorAmount($this->toMinorAmount($order['amount'])), 'datetime' => date('Y-m-d')];
    }

    private function payerCpf($extends, $attach): ?string
    {
        $sources = [$this->decodeExtra($extends), $this->decodeExtra($attach)];
        $cpf = '';
        foreach ($sources as $source) {
            if ($cpf === '' && isset($source['cpf']) && is_string($source['cpf']) && trim($source['cpf']) !== '') {
                $cpf = $source['cpf'];
            }
        }
        if ($cpf !== '' && !preg_match('/\A[0-9]{11}\z/', $cpf)) {
            return null;
        }
        return $cpf;
    }

    private function decodeExtra($value): array
    {
        if (!is_string($value)) {
            return [];
        }
        $candidates = [$value];
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $candidate = $candidates[count($candidates) - 1];
            $decoded = json_decode($candidate, true);
            if (is_array($decoded)) {
                return $decoded;
            }
            $next = html_entity_decode($candidate, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($next === $candidate) {
                break;
            }
            $candidates[] = $next;
        }
        foreach ($candidates as $candidate) {
            $decoded = base64_decode($candidate, true);
            if ($decoded === false) {
                continue;
            }
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $extra = json_decode($decoded, true);
                if (is_array($extra)) {
                    return $extra;
                }
                $next = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($next === $decoded) {
                    break;
                }
                $decoded = $next;
            }
        }
        return [];
    }

    private function findOrder($orderid): array
    {
        if (!$this->validOrderNo($orderid) || strtotime(substr($orderid, 0, 8)) === false) {
            return [];
        }
        $order = $this->getOrder($orderid);
        return $order && ($order['pay_tongdao'] ?? null) === $this->code
            && ($order['pay_orderid'] ?? null) === $orderid ? $order : [];
    }

    private function rememberUpstreamOrder($orderid, $upstreamOrder): bool
    {
        $order = $this->findOrder($orderid);
        if (!$order || !is_string($upstreamOrder) || $upstreamOrder === '') {
            return false;
        }
        if (isset($order['three_orderid']) && $order['three_orderid'] !== '' && $order['three_orderid'] !== null) {
            return (string)$order['three_orderid'] === $upstreamOrder;
        }
        $model = D('Order');
        $table = $model->getRealTableName(date('Ymd', strtotime(substr($orderid, 0, 8))));
        $model->table($table)->where(['pay_orderid' => $orderid, 'pay_tongdao' => $this->code,
            '_string' => "(three_orderid IS NULL OR three_orderid = '')"])->save(['three_orderid' => $upstreamOrder]);
        $latest = $this->findOrder($orderid);
        return $latest && ($latest['three_orderid'] ?? null) === $upstreamOrder;
    }

    private function endpoint($base, $path = ''): string
    {
        $base = is_string($base) ? trim($base) : '';
        $parts = parse_url($base);
        if (!filter_var($base, FILTER_VALIDATE_URL) || !is_array($parts) || empty($parts['host'])
            || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return '';
        }
        return $path === '' ? $base : $parts['scheme'] . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path;
    }

    private function validHttpUrl($url): bool
    {
        if (!is_string($url) || preg_match('/[\x00-\x20\x7f]/', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);
        return is_array($parts) && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
            && in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true);
    }

    private function appId($value): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $value = (string)$value;
        return trim($value) !== '' ? $value : null;
    }

    private function validOrderNo($value): bool
    {
        return is_string($value) && preg_match('/\A[0-9]{8}[A-Za-z0-9_-]*\z/', $value);
    }

    private function timestamp(): string
    {
        $parts = explode(' ', microtime());
        return $parts[1] . str_pad(substr($parts[0], 2, 3), 3, '0');
    }

    // 本地数据库可能补四位小数，只剔除末尾零，不使用浮点乘法或四舍五入。
    private function toMinorAmount($value): string
    {
        if (is_float($value)) {
            $value = json_encode($value);
        } elseif (is_int($value)) {
            $value = (string)$value;
        }
        if (!is_string($value) || !preg_match('/\A([0-9]+)(?:\.([0-9]+))?\z/', $value, $matches)) {
            return '';
        }
        $fraction = rtrim($matches[2] ?? '', '0');
        if (strlen($fraction) > 2) {
            return '';
        }
        $amount = ltrim($matches[1] . str_pad($fraction, 2, '0'), '0');
        return $amount === '' ? '0' : $amount;
    }

    private function canonicalMinor($value): string
    {
        if (!is_string($value) || !preg_match('/\A[0-9]+\z/', $value)) {
            return '';
        }
        $value = ltrim($value, '0');
        return $value === '' ? '0' : $value;
    }

    private function fromMinorAmount($value): string
    {
        $value = $this->canonicalMinor($value);
        if ($value === '') {
            return '';
        }
        $value = str_pad($value, 3, '0', STR_PAD_LEFT);
        return substr($value, 0, -2) . '.' . substr($value, -2);
    }

    private function isDirectAction($action): bool
    {
        return PHP_SAPI !== 'cli' && defined('ACTION_NAME') && strcasecmp(ACTION_NAME, $action) === 0;
    }

}
