<?php

namespace Payment\Controller;

class AtmPayIdrDFController extends PaymentController
{
    private $code = 'AtmPayIdrDF';

    public function __construct()
    {
        parent::__construct();
    }

    // 印尼银行/钱包 代付，使用实际代付净额，按字符串精确转换为分。
    public function PaymentExec($data, $config)
    {
        if ($this->isDirectAction(__FUNCTION__)) {
            return ['status' => 0, 'msg' => '请通过代付入口提交'];
        }
        $orderid = isset($data['orderid']) && is_string($data['orderid']) ? $data['orderid'] : '';
        $payCode = $this->resolvePayCode($data);
        $account = isset($data['banknumber']) && is_string($data['banknumber']) ? $data['banknumber'] : '';
        $amount = $this->amountToCents($data['money'] ?? '');
        if ($orderid === '' || $amount === '' || $amount === '0' || $payCode === ''
            || trim($account) === '' || preg_match('/[\x00-\x1F\x7F]/', $account)) {
            return ['status' => 0, 'msg' => 'AtmPay 订单、金额、印尼银行/钱包编码或收款账户无效'];
        }
        $appId = $this->appId($config['appid'] ?? '');
        $secret = $config['signkey'] ?? '';
        $gateway = $this->endpoint($config['exec_gateway'] ?? '');
        $notifyUrl = $this->buildNotifyUrl();
        if ($appId === '' || !is_string($secret) || $secret === '' || $gateway === '' || $notifyUrl === '') {
            return ['status' => 0, 'msg' => 'AtmPay 代付配置不完整'];
        }
        // 按当前通道要求直接随机生成印尼姓名、手机号和邮箱，收款账户仍使用真实订单账号。
        $firstNames = ['Budi', 'Agus', 'Andi', 'Dewi', 'Siti', 'Putri', 'Rizki', 'Dimas'];
        $lastNames = ['Santoso', 'Wijaya', 'Pratama', 'Saputra', 'Wibowo', 'Kusuma', 'Hidayat', 'Nugroho'];
        $request = [
            'appId' => $appId,
            'orderNo' => $orderid,
            'amount' => $amount,
            'payCode' => $payCode,
            'accountNo' => $account,
            'name' => $firstNames[random_int(0, count($firstNames) - 1)] . ' ' . $lastNames[random_int(0, count($lastNames) - 1)],
            'phone' => '628' . (string)random_int(100000000, 99999999999),
            'email' => 'id' . bin2hex(random_bytes(8)) . '@example.com',
            'notifyUrl' => $notifyUrl,
            'timestamp' => $this->timestamp(),
        ];
        $request['sign'] = $this->get_sign($request, $secret);
        if ($request['sign'] === '') {
            return ['status' => 0, 'msg' => 'AtmPay 代付请求参数无效'];
        }
        $logData = ['appId' => $appId, 'orderNo' => $orderid, 'amount' => $amount, 'payCode' => $payCode, 'timestamp' => $request['timestamp']];
        log_place_order($this->code, $orderid . '----提交', json_encode($logData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $beginTime = microtime(true);
        $http = $this->http_post_json($gateway, $request);
        $response = json_decode($http['body'], true);
        $safeResponse = $this->safeResponse($response);
        log_place_order($this->code, $orderid . '----返回', json_encode($safeResponse, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        try {
            logApiAddPayment('订单提交上游AtmPay', __METHOD__, $orderid, $data['out_trade_no'] ?? '',
                $gateway, $logData, $safeResponse, floor((microtime(true) - $beginTime) * 1000), '0', '1', '2');
        } catch (\Exception $exception) {
            log_place_order($this->code, $orderid . '----日志异常', '订单接口日志写入失败');
        }
        if ($http['error'] !== '' || $http['http'] !== 200 || !is_array($response)
            || !isset($response['code']) || !is_int($response['code'])) {
            return ['status' => 1, 'msg' => 'AtmPay 下单结果未知，请使用原订单号查询或联系上游确认，禁止改派'];
        }
        if ((array_key_exists('sign', $response) || (isset($response['data']) && is_array($response['data']) && array_key_exists('sign', $response['data'])))
            && !$this->validResponseSign($response, $secret)) {
            return ['status' => 1, 'msg' => 'AtmPay 下单响应验签失败，请查询原订单确认，禁止改派'];
        }
        if ($response['code'] === 101220) {
            return ['status' => 1, 'msg' => 'AtmPay 订单号重复，请查询原订单确认，禁止改派'];
        }
        if ($response['code'] !== 1) {
            return ['status' => 3, 'msg' => 'AtmPay 拒绝下单【' . $response['code'] . '】' . $this->responseMessage($response)];
        }
        $result = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        if (!$this->validResponseSign($response, $secret) || !$this->stringFields($result)
            || ($result['orderNo'] ?? null) !== $orderid || !isset($result['sysOrderNo']) || $result['sysOrderNo'] === ''
            || (isset($result['appId']) && $result['appId'] !== $appId)
            || (isset($result['amount']) && $this->canonicalCents($result['amount']) !== $amount)
            || (isset($result['payCode']) && $result['payCode'] !== $payCode)) {
            return ['status' => 1, 'msg' => 'AtmPay 下单响应校验失败，请查询原订单确认，禁止改派'];
        }
        try {
            if (!$this->rememberTransactionId($orderid, $result['sysOrderNo'], $config)) {
                return ['status' => 1, 'msg' => 'AtmPay 平台订单号保存失败或冲突，请查询原订单核对，禁止改派'];
            }
        } catch (\Throwable $exception) {
            return ['status' => 1, 'msg' => 'AtmPay 平台订单号保存异常，请查询原订单核对，禁止改派'];
        }
        return ['status' => 1, 'msg' => 'AtmPay 代付已受理，等待出款结果'];
    }

    public function notifyurl()
    {
        $data = $this->readRequestData();
        $orderid = isset($data['orderNo']) && is_string($data['orderNo']) ? $data['orderNo'] : '';
        $reply = 'fail';
        $message = '回调参数或订单不存在';
        $ipRejected = false;
        $locked = false;
        try {
            $local = $this->findOrder($orderid);
            $order = $local['order'];
            $config = $order ? M('pay_for_another')->where(['id' => $order['df_id'], 'code' => $this->code])->find() : [];
            if (!$order || !$config || ($order['code'] ?? '') !== $this->code
                || (string)($order['df_id'] ?? '') !== (string)($config['id'] ?? '')) {
                $message = '本地订单或代付配置不存在/通道不匹配';
            } elseif (!empty($config['notifyip']) && $this->verifyNotifyIp($config['notifyip'], $orderid) !== true) {
                $ipRejected = true;
                $clientIp = $this->getClientIp();
                log_place_order($this->code . '_notifyurl', $orderid . '----IP异常', $clientIp);
                $message = 'IP异常:' . $clientIp;
            } elseif (!$this->verifySign($data, $config['signkey'] ?? '') || !$this->validOrderData($data, $order, $config, true)) {
                $message = '回调验签失败或订单信息不匹配';
            } else {
                $mapped = $this->mapState($data);
                if (in_array($mapped['status'], [1, 2, 3], true)) {
                    $redis = $this->redis_connect();
                    $token = bin2hex(random_bytes(16));
                    $lockKey = $this->code . '_notify_' . $orderid;
                    $locked = (bool)$redis->set($lockKey, $token, ['nx', 'ex' => 120]);
                    if (!$locked) {
                        $message = '订单正在处理，等待回调重试';
                    } else {
                        $local = $this->findOrder($orderid);
                        $order = $local['order'];
                        if (!$order || ($order['code'] ?? '') !== $this->code
                            || (string)($order['df_id'] ?? '') !== (string)($config['id'] ?? '')
                            || !$this->validOrderData($data, $order, $config, true)
                            || !$this->rememberTransactionId($orderid, $data['sysOrderNo'], $config)) {
                            $message = '回调订单信息或平台订单号不匹配';
                        } elseif ($mapped['status'] === 1) {
                            $reply = 'SUCCESS';
                            $message = '处理中通知已接收';
                        } else {
                            $expected = $mapped['status'] === 2 ? ['2', '3'] : ['4', '5'];
                            if (in_array((string)$order['status'], ['0', '1'], true)) {
                                $this->changeStatus($order['id'], $mapped['status'], ['memo' => $mapped['msg']], $local['table']);
                                $order = $this->findOrder($orderid)['order'];
                            }
                            if ($order && in_array((string)$order['status'], $expected, true)) {
                                $reply = 'SUCCESS';
                                $message = '终态通知处理完成';
                            } else {
                                $message = '终态冲突或本地账务处理未完成';
                            }
                        }
                    }
                } else {
                    $message = '未知代付状态，保留原状态';
                }
            }
        } catch (\Throwable $exception) {
            $message = '本地账务处理异常，等待回调重试';
        } finally {
            if ($locked) {
                try {
                    $redis->eval("if redis.call('get', KEYS[1]) == ARGV[1] then return redis.call('del', KEYS[1]) else return 0 end",
                        [$lockKey, $token], 1);
                } catch (\Throwable $exception) {
                    log_place_order($this->code . '_notifyurl', $orderid . '----释放订单锁异常', '订单通知锁释放失败');
                }
            }
        }
        $logData = $this->businessLogData($data, ['orderNo', 'sysOrderNo', 'status', 'amount', 'payCode', 'timestamp']);
        log_place_order($this->code . '_notifyurl', $orderid . '----处理结果', $message);
        try {
            logApiAddNotify($orderid, 1, $logData, $ipRejected ? $message : $reply);
        } catch (\Exception $exception) {
            log_place_order($this->code . '_notifyurl', $orderid . '----日志异常', '通知接口日志写入失败');
        }
        http_response_code(200);
        header('Content-Type: text/plain; charset=utf-8');
        echo $reply;
    }

    // 后台 AJAX 余额展示入口。
    public function queryBalance()
    {
        if (!IS_AJAX) {
            return;
        }
        isLogin();
        $config = M('pay_for_another')->where(['id' => I('post.id', 1, 'intval'), 'code' => $this->code])->find();
        if (!$config) {
            $this->ajaxReturn(['status' => 0, 'msg' => '代付配置不存在']);
            return;
        }
        $result = $this->queryBalance2($config);
        if ($result['resultCode'] !== '0') {
            $this->ajaxReturn(['status' => 0, 'msg' => $result['msg']]);
            return;
        }
        $balance = htmlspecialchars($result['balance'], ENT_QUOTES, 'UTF-8');
        $frozen = htmlspecialchars($result['freezeBalance'], ENT_QUOTES, 'UTF-8');
        $html = <<<HTML
<style type="text/css">
table.hovertable {width: 200px;font-family: verdana,arial,sans-serif;font-size:11px;color:#333333;border-width: 1px;border-color: #999999;border-collapse: collapse;}
table.hovertable th {background-color:#c3dde0;border-width: 1px;padding: 8px;border-style: solid;border-color: #a9c6c9;}
table.hovertable tr {background-color:#f5f5f5;}
table.hovertable td {border-width: 1px;padding: 8px;border-style: solid;border-color: #a9c6c9;}
</style>
<table class="hovertable">
<tr><th>说明</th><th>值</th></tr>
<tr onmouseout="this.style.backgroundColor='#f5f5f5';" onmouseover="this.style.backgroundColor='#009688';"><td>可用余额</td><td><b>$balance IDR</b></td></tr>
<tr onmouseout="this.style.backgroundColor='#f5f5f5';" onmouseover="this.style.backgroundColor='#009688';"><td>冻结金额</td><td><b>$frozen IDR</b></td></tr>
</table>
HTML;
        $this->ajaxReturn(['status' => 1, 'msg' => '成功', 'data' => $html]);
    }

    public function queryBalance2($config)
    {
        if ($this->isDirectAction(__FUNCTION__)) {
            return ['resultCode' => '1', 'msg' => '请通过后台余额入口查询'];
        }
        $appId = $this->appId($config['appid'] ?? '');
        $secret = $config['signkey'] ?? '';
        $gateway = $this->endpoint($config['serverreturn'] ?? '', $config['exec_gateway'] ?? '', '/exposed/v1/query/balance');
        if ($appId === '' || !is_string($secret) || $secret === '' || $gateway === '') {
            return ['resultCode' => '1', 'msg' => 'AtmPay 余额查询配置不完整'];
        }
        $request = ['appId' => $appId, 'timestamp' => $this->timestamp()];
        $request['sign'] = $this->get_sign($request, $secret);
        $http = $this->http_post_json($gateway, $request);
        $response = json_decode($http['body'], true);
        log_place_order($this->code . '_queryBalance', '返回', json_encode($this->safeResponse($response), JSON_UNESCAPED_UNICODE));
        $result = is_array($response) && isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        if ($http['error'] !== '' || $http['http'] !== 200 || !is_array($response) || ($response['code'] ?? null) !== 1
            || !$this->validResponseSign($response, $secret) || !$this->stringFields($result)
            || !isset($result['availableBalance'], $result['frozenAmount'])) {
            return ['resultCode' => '1', 'msg' => 'AtmPay 余额查询失败或响应校验失败'];
        }
        $balance = $this->centsToAmount($result['availableBalance']);
        $frozen = $this->centsToAmount($result['frozenAmount']);
        if ($balance === '' || $frozen === '') {
            return ['resultCode' => '1', 'msg' => 'AtmPay 余额金额格式无效'];
        }
        return ['resultCode' => '0', 'balance' => $balance, 'freezeBalance' => $frozen, 'currency' => 'IDR'];
    }

    public function PaymentQuery($data, $config)
    {
        if ($this->isDirectAction(__FUNCTION__)) {
            return ['status' => 7, 'msg' => '请通过代付查单入口查询'];
        }
        $orderid = isset($data['orderid']) && is_string($data['orderid']) ? $data['orderid'] : '';
        $appId = $this->appId($config['appid'] ?? '');
        $secret = $config['signkey'] ?? '';
        $gateway = $this->endpoint($config['query_gateway'] ?? '', $config['exec_gateway'] ?? '', '/exposed/v1/query/withdraw');
        if ($orderid === '' || $this->resolvePayCode($data) === '' || $appId === '' || !is_string($secret) || $secret === '' || $gateway === '') {
            return ['status' => 7, 'msg' => 'AtmPay 查单配置不完整'];
        }
        $request = ['appId' => $appId, 'orderNo' => $orderid, 'timestamp' => $this->timestamp()];
        $request['sign'] = $this->get_sign($request, $secret);
        $http = $this->http_post_json($gateway, $request);
        $response = json_decode($http['body'], true);
        log_place_order($this->code . '_PaymentQuery', $orderid, json_encode($this->safeResponse($response), JSON_UNESCAPED_UNICODE));
        $result = is_array($response) && isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        if ($http['error'] !== '' || $http['http'] !== 200 || !is_array($response) || ($response['code'] ?? null) !== 1
            || !$this->validResponseSign($response, $secret) || !$this->validOrderData($result, $data, $config)) {
            return ['status' => 7, 'msg' => 'AtmPay 查单失败或响应校验失败，保留原状态'];
        }
        return $this->mapState($result);
    }

    public function PaymentVoucher($data, $config)
    {
        // AtmPay 当前文档未提供代付凭证接口。
        return false;
    }

    private function http_post_json($url, $postData, $options = array())
    {
        if ($this->endpoint($url) === '' || !$this->stringFields($postData)
            || !isset($postData['sign'], $postData['timestamp']) || !preg_match('/\A[0-9a-f]{32}\z/', $postData['sign'])
            || !preg_match('/\A[0-9]{13}\z/', $postData['timestamp'])
            || abs((float)$postData['timestamp'] - microtime(true) * 1000) > 300000
            || ($json = json_encode($postData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) {
            return ['body' => '', 'error' => '请求参数无效或已过期', 'http' => 0];
        }
        $curl = curl_init($url);
        if ($curl === false) {
            return ['body' => '', 'error' => 'HTTP 客户端初始化失败', 'http' => 0];
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $body = curl_exec($curl);
        $result = ['body' => $body === false ? '' : $body, 'error' => curl_error($curl), 'http' => (int)curl_getinfo($curl, CURLINFO_HTTP_CODE)];
        curl_close($curl);
        return $result;
    }

    private function get_sign($param, $key)
    {
        if (!is_array($param) || !is_string($key) || $key === '' || !$this->stringFields($param)) {
            return '';
        }
        ksort($param, SORT_STRING);
        $parts = [];
        foreach ($param as $name => $value) {
            if ($name !== 'sign' && $value !== '') {
                $parts[] = $name . '=' . $value;
            }
        }
        $parts[] = 'key=' . $key;
        return md5(implode('&', $parts));
    }

    private function verifySign(array $data, $secret): bool
    {
        $sign = $data['sign'] ?? null;
        if (!is_string($sign) || !preg_match('/\A[0-9a-f]{32}\z/', $sign)) {
            return false;
        }
        $expected = $this->get_sign($data, $secret);
        return $expected !== '' && hash_equals($expected, $sign);
    }

    private function validResponseSign(array $response, $secret): bool
    {
        if (!isset($response['data']) || !is_array($response['data'])) {
            return false;
        }
        $data = $response['data'];
        if (array_key_exists('sign', $data) && !$this->verifySign($data, $secret)) {
            return false;
        }
        if (array_key_exists('sign', $response)) {
            $data['sign'] = $response['sign'];
            if (!$this->verifySign($data, $secret)) {
                return false;
            }
        }
        return true;
    }

    private function validOrderData(array $data, array $order, array $config, $notify = false): bool
    {
        if (!$this->stringFields($data) || !isset($data['orderNo'], $data['sysOrderNo'], $data['status'], $data['amount'], $data['payCode'], $order['orderid'], $order['money'])
            || $data['orderNo'] !== (string)$order['orderid'] || $data['sysOrderNo'] === ''
            || $this->resolvePayCode($order) === '' || $data['payCode'] !== $this->resolvePayCode($order)
            || !preg_match('/\A[0-9]+\z/', $data['amount']) || $this->amountToCents($order['money']) !== $this->canonicalCents($data['amount'])
            || (isset($order['three_orderid']) && $order['three_orderid'] !== '' && (string)$order['three_orderid'] !== $data['sysOrderNo'])) {
            return false;
        }
        if ($notify) {
            // 回调可能重试数天，仅核时间戳格式，不套用请求五分钟有效期。
            return isset($data['timestamp']) && preg_match('/\A[0-9]{13}\z/', $data['timestamp']) === 1;
        }
        return isset($data['appId']) && $data['appId'] === $this->appId($config['appid'] ?? '');
    }

    private function mapState(array $data): array
    {
        switch ($data['status'] ?? '') {
            case '1': return ['status' => 1, 'msg' => 'AtmPay 代付处理中'];
            case '2': return ['status' => 2, 'msg' => 'AtmPay 代付成功'];
            case '3': return ['status' => 3, 'msg' => 'AtmPay 代付失败'];
            default: return ['status' => 7, 'msg' => 'AtmPay 代付状态未知，保留原状态'];
        }
    }

    private function rememberTransactionId($orderid, $transactionId, array $config): bool
    {
        $local = $this->findOrder($orderid);
        $order = $local['order'];
        if (!$order || !isset($order['id'], $order['df_id'], $config['id']) || ($order['code'] ?? '') !== $this->code
            || (string)$order['df_id'] !== (string)$config['id'] || ($order['orderid'] ?? null) !== $orderid
            || !is_string($transactionId) || $transactionId === '') {
            return false;
        }
        if (isset($order['three_orderid']) && $order['three_orderid'] !== '') {
            return (string)$order['three_orderid'] === $transactionId;
        }
        D('Wttklist')->table($local['table'])->where([
            'id' => $order['id'], 'orderid' => $orderid, 'df_id' => $config['id'], 'code' => $this->code,
            '_string' => "(three_orderid IS NULL OR three_orderid = '')",
        ])->save(['three_orderid' => $transactionId]);
        $latest = $this->findOrder($orderid)['order'];
        return $latest && ($latest['code'] ?? '') === $this->code && ($latest['orderid'] ?? null) === $orderid
            && (string)($latest['id'] ?? '') === (string)$order['id'] && (string)($latest['df_id'] ?? '') === (string)$config['id']
            && ($latest['three_orderid'] ?? null) === $transactionId;
    }

    private function findOrder($orderid): array
    {
        $model = D('Wttklist');
        $date = $model->getDateFromOrderId($orderid);
        return $date === false ? ['order' => [], 'table' => '']
            : ['order' => (array)$model->findByOrderId($orderid), 'table' => $model->getRealTableName($date)];
    }

    private function readRequestData(): array
    {
        $data = json_decode(file_get_contents('php://input'), true);
        return is_array($data) ? $data : [];
    }

    private function resolvePayCode(array $data): string
    {
        $allowed = explode(' ', 'DANA OVO LINKAJA GOPAY SHOPEEPAY MANDIRI BRI BNI BTN BSI BCA CIMB DANAMON PERMATA PANIN MAYBANK MEGA OCBC UOB CITIBANK DBS BUKOPIN BTPN JENIUS JAGO NEO SEABANK SAQU ALADIN BCAD KROM AMAR RAYA MANTAP ALTO BJB DKI JATIM JATENG DIY BALI SUMUT NAGARI RIAU_KEPRI SUMSEL LAMPUNG JAMBI BENGKULU ACEH KALBAR KALSEL KALTENG KALTIM SULSEL SULUT SULTENG SULTRA NTB NTT MALUKU PAPUA BANTEN ARTHA SINARMAS COMMONWEALTH MNC HANA SHINHAN WOORI GANESHA NOBU VICTORIA JTRUST MASPION HIBANK INDEX BUMI_ARTA MESTIKA INA CAPITAL MULTI_ARTA OKE QNB CTBC SBI IBK BOI SAHABAT SUPERBANK PRIMA HSBC SCB ANZ BOC ICBC CCB JPMORGAN BOA MUFG MIZUHO DEUTSCHE BANGKOK BCA_SYAR MEGA_SYAR BUKOPIN_SYAR BTPN_SYAR BJB_SYAR VICTORIA_SYAR PANIN_SYAR AGRO ARTOS WINDU ANTAR SWADESI KESAWAN HARDA MAYORA FAMA BISNIS CNB BPR_KS BSM BRIS BNIS ROYAL EKONOMI LIPPO BUANA BNP PUNDI EKSEKUTIF ANDARA DINAR AGRIS MITRA JASA_JAKARTA');
        $bank = isset($data['bankname']) && (is_string($data['bankname']) || is_int($data['bankname']))
            ? strtoupper(trim((string)$data['bankname'])) : '';
        $type = isset($data['type']) && is_string($data['type']) ? strtoupper(trim($data['type'])) : '';
        // 对外银行编号按真实银行名称对应 AtmPay，不能复用其他上游同名但错位的编码。
        // 更名关系不明确或 AtmPay 无同名枚举的编号保持未支持，避免派往其他银行。
        $bankCodeMap = [
            '9001' => 'BRI', '9002' => 'MANDIRI', '9003' => 'BNI', '9004' => 'DANAMON',
            '9005' => 'PERMATA', '9006' => 'BCA', '9007' => 'MAYBANK', '9008' => 'PANIN',
            '9009' => 'CIMB', '9010' => 'UOB', '9011' => 'OCBC', '9012' => 'CITIBANK',
            '9013' => 'WINDU', '9014' => 'ARTHA', '9015' => 'HSBC', '9016' => 'MUFG',
            '9017' => 'DBS', '9018' => 'SCB', '9019' => 'CAPITAL', '9020' => 'ANZ',
            '9021' => 'BOC', '9022' => 'BUMI_ARTA', '9023' => 'EKONOMI', '9024' => 'ANTAR',
            '9027' => 'JTRUST', '9029' => 'BJB', '9030' => 'DKI', '9031' => 'DIY',
            '9032' => 'JATENG', '9033' => 'JATIM', '9034' => 'JAMBI', '9035' => 'ACEH',
            '9036' => 'SUMUT', '9037' => 'NAGARI', '9038' => 'RIAU_KEPRI', '9039' => 'SUMSEL',
            '9040' => 'LAMPUNG', '9041' => 'KALSEL', '9042' => 'KALBAR', '9043' => 'KALTIM',
            '9044' => 'KALTENG', '9045' => 'SULSEL', '9046' => 'SULUT', '9047' => 'NTB',
            '9048' => 'BALI', '9049' => 'NTT', '9050' => 'MALUKU', '9051' => 'PAPUA',
            '9052' => 'BENGKULU', '9053' => 'SULTENG', '9054' => 'SULTRA', '9055' => 'BNP',
            '9056' => 'BOI', '9058' => 'MESTIKA', '9059' => 'SINARMAS', '9060' => 'MASPION',
            '9061' => 'GANESHA', '9062' => 'ICBC', '9063' => 'QNB', '9064' => 'BTN',
            '9065' => 'WOORI', '9066' => 'BTPN', '9068' => 'VICTORIA_SYAR', '9069' => 'BRIS',
            '9070' => 'BJB_SYAR', '9071' => 'MEGA', '9072' => 'BUKOPIN', '9073' => 'BSM',
            '9074' => 'JASA_JAKARTA', '9075' => 'HANA', '9076' => 'MNC', '9078' => 'AGRO',
            '9080' => 'ROYAL', '9081' => 'NOBU', '9082' => 'MEGA_SYAR', '9083' => 'INA',
            '9084' => 'PANIN_SYAR', '9085' => 'BUKOPIN_SYAR', '9086' => 'SAHABAT', '9088' => 'DINAR',
            '9089' => 'SEABANK', '9090' => 'BCA_SYAR', '9091' => 'ARTOS', '9092' => 'BTPN_SYAR',
            '9093' => 'MULTI_ARTA', '9094' => 'MAYORA', '9095' => 'INDEX', '9096' => 'EKSEKUTIF',
            '9097' => 'CNB', '9098' => 'VICTORIA', '9099' => 'HARDA', '9101' => 'BPR_KS',
            '9109' => 'IBK', '9110' => 'CTBC', '9111' => 'COMMONWEALTH', '9115' => 'DANA',
            '9116' => 'OVO', '9117' => 'GOPAY', '9118' => 'LINKAJA', '9119' => 'SHOPEEPAY',
            '9120' => 'BSI', '9121' => 'AMAR', '9122' => 'ALADIN', '9123' => 'CCB',
            '9125' => 'MEGA_SYAR', '9126' => 'BANTEN', '9127' => 'BANGKOK', '9128' => 'AMAR',
            '9129' => 'ANDARA', '9131' => 'SBI', '9132' => 'NEO', '9138' => 'FAMA',
            '9139' => 'EKSEKUTIF', '9140' => 'MULTI_ARTA', '9144' => 'PRIMA', '9145' => 'MEGA_SYAR',
            '9148' => 'BISNIS', '9152' => 'SWADESI', '9155' => 'ANTAR', '9156' => 'DEUTSCHE',
            '9159' => 'MIZUHO', '9162' => 'BANGKOK', '9164' => 'BOA',
        ];
        $resolved = isset($bankCodeMap[$bank]) ? $bankCodeMap[$bank] : (in_array($bank, $allowed, true) ? $bank : '');
        $wallets = ['DANA', 'OVO', 'GOPAY', 'LINKAJA', 'SHOPEEPAY'];
        if (in_array($type, $wallets, true)) {
            // 钱包类型可独立指定；若同时填写银行字段，必须与钱包一致。
            return $bank === '' || $resolved === $type ? $type : '';
        }
        return $resolved;
    }

    private function appId($value): string
    {
        return is_string($value) || is_int($value) ? trim((string)$value) : '';
    }

    private function buildNotifyUrl(): string
    {
        $domain = trim((string)(C('NOTIFY_DOMAIN') ?: C('DOMAIN')));
        $base = preg_match('#^[a-z][a-z0-9+.-]*://#i', $domain) ? $domain : 'https://' . $domain;
        $url = rtrim($base, '/') . '/Payment_' . $this->code . '_notifyurl.html';
        $parts = parse_url($url);
        return filter_var($url, FILTER_VALIDATE_URL) !== false && !empty($parts['host']) && isset($parts['scheme'])
            && in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['fragment']) && !isset($parts['query']) ? $url : '';
    }

    private function endpoint($configured, $fallback = '', $path = ''): string
    {
        $configured = is_string($configured) ? trim($configured) : '';
        $base = $configured !== '' ? $configured : (is_string($fallback) ? trim($fallback) : '');
        $parts = parse_url($base);
        if (!filter_var($base, FILTER_VALIDATE_URL) || empty($parts['host']) || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return '';
        }
        return $configured !== '' || $path === '' ? $base
            : $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path;
    }

    private function amountToCents($value): string
    {
        if (is_int($value)) {
            $value = (string)$value;
        } elseif (is_float($value) && is_finite($value)) {
            $value = json_encode($value);
        }
        if (!is_string($value) || !preg_match('/\A([0-9]+)(?:\.([0-9]+))?\z/', $value, $matches)) {
            return '';
        }
        $whole = ltrim($matches[1], '0');
        $fraction = rtrim($matches[2] ?? '', '0');
        if (strlen($fraction) > 2) {
            return '';
        }
        return $this->canonicalCents(($whole === '' ? '0' : $whole) . str_pad($fraction, 2, '0'));
    }

    private function canonicalCents($value): string
    {
        if (!is_string($value) || !preg_match('/\A[0-9]+\z/', $value)) {
            return '';
        }
        $value = ltrim($value, '0');
        return $value === '' ? '0' : $value;
    }

    private function centsToAmount($value): string
    {
        $value = $this->canonicalCents($value);
        if ($value === '') {
            return '';
        }
        $value = str_pad($value, 3, '0', STR_PAD_LEFT);
        return substr($value, 0, -2) . '.' . substr($value, -2);
    }

    private function timestamp(): string
    {
        return sprintf('%.0f', floor(microtime(true) * 1000));
    }

    private function stringFields($data): bool
    {
        if (!is_array($data)) {
            return false;
        }
        foreach ($data as $name => $value) {
            if (!is_string($name) || !preg_match('/\A[\x21-\x7E]+\z/', $name) || !is_string($value)) {
                return false;
            }
        }
        return true;
    }

    private function safeResponse($response): array
    {
        if (!is_array($response)) {
            return ['result' => '响应不是有效 JSON'];
        }
        $safe = ['code' => isset($response['code']) && is_int($response['code']) ? $response['code'] : null];
        if (isset($response['data']) && is_array($response['data'])) {
            $safe['data'] = $this->businessLogData($response['data'], ['orderNo', 'sysOrderNo', 'status', 'amount', 'payCode', 'availableBalance', 'frozenAmount', 'referenceNo']);
        }
        return $safe;
    }

    private function businessLogData(array $data, array $fields): array
    {
        $safe = [];
        foreach ($fields as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $safe[$field] = $data[$field];
            }
        }
        return $safe;
    }

    private function responseMessage(array $response): string
    {
        return isset($response['msg']) && is_string($response['msg']) ? $response['msg'] : '上游返回失败';
    }

    private function isDirectAction($action): bool
    {
        return PHP_SAPI !== 'cli' && defined('ACTION_NAME') && strcasecmp(ACTION_NAME, $action) === 0;
    }
}
