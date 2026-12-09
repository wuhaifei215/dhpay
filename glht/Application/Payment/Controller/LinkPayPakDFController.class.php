<?php

namespace Payment\Controller;

class LinkPayPakDFController extends PaymentController
{
    private const BUSINESS_TYPE = 1;
    private const CREATE_PATH = '/api/pay/create/order';
    private const QUERY_PATH = '/api/pay/query/order';
    private const BALANCE_PATH = '/api/pay/merchant/balance';

    private $code = 'LinkPayPakDF';

    // Linkpay 巴基斯坦代付，钱包号通过 phone 提交，金额单位为 PKR。
    public function PaymentExec($data, $config)
    {
        if ($this->isDirectAction(__FUNCTION__)) {
            return $this->submissionResult(7, '请通过代付入口提交');
        }
        $orderId = (string)($data['orderid'] ?? '');
        if ($orderId === '') {
            return $this->submissionResult(7, '代付订单号不能为空');
        }
        $local = $this->findOrder($orderId);
        $order = $local['order'];
        if (!$order || ($order['currency'] ?? '') !== 'PKR' || self::formatAmount($order['money'] ?? '') === '') {
            log_place_order($this->code, $orderId . '----未提交', '本地缺少有效的 PKR 代付订单');
            return false;
        }
        if ((string)$order['status'] !== '0' || !empty($order['three_orderid'])) {
            return $this->submissionResult(7, '订单已提交或已处理，请查询原订单');
        }

        $wallets = ['EASYPAISA' => 'ep', 'JAZZCASH' => 'jz'];
        $bankName = strtoupper(trim((string)($data['bankname'] ?? '')));
        if (!isset($wallets[$bankName])) {
            return $this->submissionResult(7, '仅支持 Easypaisa 和 JazzCash 钱包');
        }

        $phone = self::normalizePhone($data['banknumber'] ?? '');
        $accountName = trim((string)($data['bankfullname'] ?? ''));
        $amount = self::formatAmount($data['money'] ?? '');
        if ($phone === '' || $accountName === '' || $amount === '') {
            return $this->submissionResult(7, '收款钱包号、姓名或金额无效');
        }
        if (!self::sameAmount($order['money'], $amount)) {
            return $this->submissionResult(7, '提交金额与本地代付订单不匹配');
        }
        $merchantId = self::merchantId($config['mch_id'] ?? '');
        $secret = (string)($config['signkey'] ?? '');
        $gateway = self::endpoint($config['exec_gateway'] ?? '', self::CREATE_PATH);
        $notifyUrl = $this->buildNotifyUrl();
        if ($gateway === '' || $notifyUrl === '' || $merchantId === null || trim($secret) === '' || empty($config['id'])) {
            return $this->submissionResult(7, 'Linkpay 代付配置不完整');
        }
        $request = [
            'type' => self::BUSINESS_TYPE,
            'merchantId' => $merchantId,
            'merchantOrderNo' => $orderId,
            'orderAmount' => $amount,
            'notifyUrl' => $notifyUrl,
            'bankType' => $wallets[$bankName],
            'phone' => $phone,
            'accountName' => $accountName,
        ];
        $request['sign'] = self::makeSignature($request, $secret);

        // 提交前绑定通道并转为处理中，接收早到回调，也避免其他任务重新出款。
        $route = ['status' => 1, 'memo' => '正在向 Linkpay 提交，等待确认'];
        if ((string)$order['df_id'] !== (string)$config['id'] || $order['code'] !== $this->code) {
            $rate = $config['cost_rate'] ?? '0';
            $rateType = (int)($config['rate_type'] ?? 0);
            $route += ['df_id' => $config['id'], 'code' => $this->code, 'df_name' => $config['title'] ?? '',
                'channel_mch_id' => $config['mch_id'], 'cost_rate' => $rate, 'rate_type' => $rateType,
                'cost' => $rateType ? bcmul($order['tkmoney'], $rate, 4) : $rate];
        }
        $where = ['id' => $order['id'], 'orderid' => $orderId, 'status' => 0];
        if (!D('Wttklist')->table($local['table'])->where($where)->save($route)) {
            return $this->submissionResult(7, '订单已被其他任务处理，请查询原订单');
        }

        $logRequest = $request;
        unset($logRequest['phone'], $logRequest['accountName'], $logRequest['sign']);
        log_place_order($this->code, $orderId . '----提交', json_encode($logRequest, JSON_UNESCAPED_SLASHES));
        $beginTime = microtime(true);
        $http = $this->postJson($gateway, $request);
        $response = json_decode($http['body'], true);
        $result = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        log_place_order($this->code, $orderId . '----返回', $http['body']);
        try {
            logApiAddPayment('订单提交三方' . $this->code, __METHOD__, $orderId, $data['out_trade_no'] ?? '',
                $gateway, $logRequest, is_array($response) ? $response : $http,
                (int)((microtime(true) - $beginTime) * 1000), '0', '1', '2');
        } catch (\Exception $exception) {
            log_place_order($this->code, $orderId . '----日志异常', $exception->getMessage());
        }

        if ($http['error'] === '' && $http['http'] === 200 && (string)($response['code'] ?? '') === '200'
            && isset($result['orderNo'], $result['orderAmount']) && is_string($result['orderNo'])
            && $result['orderNo'] !== '' && self::sameAmount($result['orderAmount'], $amount)) {
            $this->savePlatformOrder($orderId, $result['orderNo'], $config['id']);
            return $this->submissionResult(1, '申请成功，等待出款结果');
        }

        // 文档给出了余额不足的明确拒单报文，其他异常保留为待确认。
        if ($http['error'] === '' && in_array($http['http'], [200, 500], true)
            && (string)($response['code'] ?? '') === '500' && ($response['message'] ?? '') === '余额不足'
            && array_key_exists('data', $response) && $response['data'] === null) {
            $error = $this->settleOrder($orderId, $config['id'], $amount, false, '上游余额不足');
            if ($error === '') {
                // 退款已由本控制器完成，返回中性状态以免旧调度器再次退款。
                return $this->submissionResult(7, '上游余额不足');
            }
            log_place_order($this->code, $orderId . '----账务结果', $error);
        }
        return $this->submissionResult(7, '下单结果待确认，请查原订单，禁止改派');
    }

    public function notifyurl()
    {
        $data = $this->readRequestData();
        $orderId = isset($data['mchOrderNo']) && is_string($data['mchOrderNo']) ? $data['mchOrderNo'] : '';
        $reply = 'fail';
        $local = $this->findOrder($orderId);
        $order = $local['order'];
        $config = $order ? M('pay_for_another')->where(['id' => $order['df_id'], 'code' => $this->code])->find() : [];

        if (!$order || $order['orderid'] !== $orderId || !$config) {
            $message = '本地订单或代付配置不存在';
        } elseif (!empty($config['notifyip']) && !$this->verifyNotifyIp($config['notifyip'], $orderId)) {
            $message = '回调 IP 校验失败';
        } elseif (!self::verifySignature($data, $config['signkey'])) {
            $message = '回调验签失败';
        } elseif (!isset($data['mchId'], $data['orderNo'], $data['orderAmount'])
            || self::merchantId($data['mchId']) === null
            || self::merchantId($data['mchId']) !== self::merchantId($config['mch_id'])
            || !is_string($data['orderNo']) || $data['orderNo'] === ''
            || (!empty($order['three_orderid']) && $order['three_orderid'] !== $data['orderNo'])
            || !self::sameAmount($data['orderAmount'], $order['money'])) {
            $message = '回调订单信息不匹配';
        } else {
            $code = (string)($data['code'] ?? '');
            if ($code === '1' || $code === '2') {
                $memo = $code === '1' ? '代付成功' : '代付驳回';
                if ($code === '2' && isset($data['message']) && is_string($data['message']) && $data['message'] !== '') {
                    $memo .= '-' . $data['message'];
                }
                $message = $this->settleOrder($orderId, $config['id'], $data['orderAmount'], $code === '1', $memo, $data['orderNo']);
                if ($message === '') {
                    $reply = 'success';
                }
            } elseif ($code === '3') {
                $message = '上游代付逆转，请人工核对账务';
                $reply = 'success';
            } else {
                $message = '未知代付回调状态';
            }
        }
        $this->writeNotifyLog($orderId, $data, $message !== '' ? $message : $reply);
        header('Content-Type: text/plain; charset=utf-8');
        echo $reply;
    }

    public function PaymentQuery($data, $config)
    {
        // 查单与回调共用同一账务入口，调用方只读取查询结果。
        if ($this->isDirectAction(__FUNCTION__)) {
            return $this->queryResult(7, '请通过代付查单入口查询');
        }
        $merchantId = self::merchantId($config['mch_id'] ?? '');
        $secret = (string)($config['signkey'] ?? '');
        $orderId = (string)($data['orderid'] ?? '');
        $base = !empty($config['query_gateway']) ? $config['query_gateway'] : ($config['exec_gateway'] ?? '');
        $gateway = self::endpoint($base, self::QUERY_PATH);
        if ($gateway === '' || $merchantId === null || trim($secret) === '' || $orderId === '' || empty($config['id'])) {
            return $this->queryResult(7, 'Linkpay 代付查单配置不完整');
        }

        $request = ['type' => self::BUSINESS_TYPE, 'merchantId' => $merchantId, 'merchantOrderNo' => $orderId];
        $request['sign'] = self::makeSignature($request, $secret);
        $http = $this->postJson($gateway, $request);
        log_place_order($this->code . '_PaymentQuery', $orderId, $http['body']);
        $response = json_decode($http['body'], true);
        $result = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        if ($http['error'] !== '' || $http['http'] !== 200 || (string)($response['code'] ?? '') !== '200'
            || !isset($result['merchantId'], $result['merchantOrderNo'], $result['orderAmount'], $data['money'])
            || self::merchantId($result['merchantId']) !== $merchantId
            || $result['merchantOrderNo'] !== $orderId
            || !self::sameAmount($result['orderAmount'], $data['money'])) {
            return $this->queryResult(7, '查单失败或订单信息不匹配');
        }

        $status = (string)($result['status'] ?? '');
        if ($status === '0') {
            return $this->queryResult(1, '代付处理中');
        }
        if (!in_array($status, ['1', '3', '4'], true)) {
            return $this->queryResult(7, '上游代付状态待确认');
        }
        $success = $status !== '3';
        $memo = $success ? '代付成功' : '代付驳回';
        $error = $this->settleOrder($orderId, $config['id'], $result['orderAmount'], $success, $memo);
        if ($error !== '') {
            log_place_order($this->code . '_PaymentQuery', $orderId . '----账务结果', $error);
            return $this->queryResult(7, $error);
        }
        return $this->queryResult($success ? 2 : 3, $memo);
    }

    public function queryBalance2($config)
    {
        if ($this->isDirectAction(__FUNCTION__)) {
            return ['resultCode' => '1', 'msg' => '请通过后台余额入口查询'];
        }
        $merchantId = self::merchantId($config['mch_id'] ?? '');
        $secret = (string)($config['signkey'] ?? '');
        $base = !empty($config['serverreturn']) ? $config['serverreturn'] : ($config['exec_gateway'] ?? '');
        $gateway = self::endpoint($base, self::BALANCE_PATH);
        if ($gateway === '' || $merchantId === null || trim($secret) === '') {
            return ['resultCode' => '1', 'msg' => 'Linkpay 余额查询配置不完整'];
        }

        $request = ['merchantId' => $merchantId];
        $request['sign'] = self::makeSignature($request, $secret);
        $http = $this->postJson($gateway, $request);
        log_place_order($this->code . '_queryBalance', '返回', $http['body']);
        $response = json_decode($http['body'], true);
        if ($http['error'] !== '' || $http['http'] !== 200 || (string)($response['code'] ?? '') !== '200'
            || !isset($response['data']['balance']) || !is_numeric($response['data']['balance'])) {
            return ['resultCode' => '1', 'msg' => 'Linkpay 余额查询失败'];
        }
        return ['resultCode' => '0', 'balance' => $response['data']['balance'],
            'freezeBalance' => $response['data']['freezeBalance'] ?? '', 'currency' => 'PKR'];
    }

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
        $balance = htmlspecialchars((string)$result['balance'], ENT_QUOTES, 'UTF-8');
        $frozen = htmlspecialchars((string)$result['freezeBalance'], ENT_QUOTES, 'UTF-8');
        $html = '<table class="hovertable"><tr><th>说明</th><th>值</th></tr>'
            . '<tr><td>可用余额</td><td>' . $balance . ' PKR</td></tr>'
            . '<tr><td>冻结余额</td><td>' . $frozen . ' PKR</td></tr></table>';
        $this->ajaxReturn(['status' => 1, 'msg' => '成功', 'data' => $html]);
    }

    private function settleOrder($orderId, $configId, $amount, $success, $memo, $platformOrder = '')
    {
        // 锁住订单，保证退款流水、余额与订单终态在同一个事务内提交。
        $inTransaction = false;
        try {
            $model = D('Wttklist');
            if (!$success) {
                D('Moneychange');
            }
            $transaction = M()->db();
            if (!$transaction->startTrans()) {
                return '本地账务事务启动失败';
            }
            $inTransaction = true;
            $local = $this->findOrder($orderId, true);
            $order = $local['order'];
            if (!$order || $order['code'] !== $this->code || (string)$order['df_id'] !== (string)$configId
                || !self::sameAmount($amount, $order['money'])
                || ($platformOrder !== '' && !empty($order['three_orderid']) && $order['three_orderid'] !== $platformOrder)) {
                return '订单信息不匹配';
            }
            $status = (string)$order['status'];
            $pending = in_array($status, ['0', '1'], true);
            $final = $success ? '2' : '4';
            $notified = $success ? '3' : '5';
            if (!$pending && $status !== $final && $status !== $notified) {
                return '代付终态冲突，请人工核对';
            }
            $changes = $platformOrder !== '' && empty($order['three_orderid']) ? ['three_orderid' => $platformOrder] : [];
            $where = ['id' => $order['id']];
            if ($pending && !$success) {
                // 复用现有退款流水逻辑，通知在事务提交之后发送。
                if (!Reject(['id' => $order['id'], 'status' => $final, 'message' => $memo], $changes, $local['table'], 0)) {
                    return '本地退款未完成';
                }
            } else {
                if ($pending) {
                    $changes += ['status' => $final, 'cldatetime' => date('Y-m-d H:i:s'), 'memo' => $memo];
                }
                if ($changes && !$model->table($local['table'])->where($where)->save($changes)) {
                    return '本地代付状态保存失败';
                }
            }
            if (!$transaction->commit()) {
                return '本地账务事务提交失败';
            }
            $inTransaction = false;
            if ($status !== $notified) {
                $redis = $this->redis_connect();
                $redis->del($orderId);
                if (!$redis->rPush('notifyList_DF', $orderId)) {
                    return '商户通知入队失败';
                }
            }
            return '';
        } catch (\Throwable $exception) {
            log_place_order($this->code, $orderId . '----账务异常', $exception->getMessage());
            return '本地账务处理异常';
        } finally {
            if ($inTransaction) {
                $transaction->rollback();
            }
        }
    }

    private function findOrder($orderId, $forUpdate = false)
    {
        $model = D('Wttklist');
        $date = $model->getDateFromOrderId($orderId);
        if ($date === false) {
            return ['order' => [], 'table' => ''];
        }
        $table = $model->getRealTableName($date);
        $order = $forUpdate
            ? $model->table($table)->where(['orderid' => $orderId])->lock(true)->find()
            : $model->findByOrderId($orderId);
        return ['order' => (array)$order, 'table' => $table];
    }

    private function savePlatformOrder($orderId, $platformOrder, $configId)
    {
        try {
            $model = D('Wttklist');
            $date = $model->getDateFromOrderId($orderId);
            if ($date !== false) {
                $model->table($model->getRealTableName($date))
                    ->where(['orderid' => $orderId, 'df_id' => $configId,
                        '_string' => "(three_orderid IS NULL OR three_orderid = '')"])
                    ->save(['three_orderid' => $platformOrder]);
            }
        } catch (\Exception $exception) {
            log_place_order($this->code, $orderId . '----保存上游订单号失败', $exception->getMessage());
        }
    }

    private function buildNotifyUrl()
    {
        $domain = trim((string)(C('NOTIFY_DOMAIN') ?: C('DOMAIN')));
        if ($domain === '') {
            return '';
        }
        $base = preg_match('#^https?://#i', $domain) ? $domain : 'https://' . $domain;
        $url = rtrim($base, '/') . '/Payment_' . $this->code . '_notifyurl.html';
        return filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : '';
    }

    private function isDirectAction($action)
    {
        return PHP_SAPI !== 'cli' && defined('ACTION_NAME') && strcasecmp(ACTION_NAME, $action) === 0;
    }

    private function submissionResult($status, $message)
    {
        return ['status' => $status, 'msg' => $message];
    }

    private function queryResult($status, $message)
    {
        // 旧查单入口只把数组交给通用结算，单笔查询仍可读取结果文案。
        return new class(['status' => $status, 'msg' => $message]) extends \ArrayObject {
            public function __toString(): string
            {
                return $this['msg'];
            }
        };
    }

    protected function readRequestData()
    {
        $data = json_decode(file_get_contents('php://input'), true);
        return is_array($data) ? $data : [];
    }

    protected function postJson($url, array $data)
    {
        if ($url === '' || ($json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) {
            return ['body' => '', 'error' => '请求地址或参数无效', 'http' => 0];
        }
        $curl = curl_init($url);
        if ($curl === false) {
            return ['body' => '', 'error' => 'HTTP 客户端初始化失败', 'http' => 0];
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=UTF-8', 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 40,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $body = curl_exec($curl);
        $result = [
            'body' => $body === false ? '' : $body,
            'error' => curl_error($curl),
            'http' => (int) curl_getinfo($curl, CURLINFO_HTTP_CODE),
        ];
        curl_close($curl);
        return $result;
    }

    private function writeNotifyLog($orderId, array $data, $message)
    {
        log_place_order($this->code . '_notifyurl', $orderId . '----处理结果', $message);
        $logData = array_intersect_key($data, array_flip(['code', 'mchId', 'mchOrderNo', 'orderNo', 'orderAmount']));
        try {
            logApiAddNotify($orderId, 1, $logData, $message);
        } catch (\Exception $exception) {
            log_place_order($this->code . '_notifyurl', $orderId . '----日志异常', $exception->getMessage());
        }
    }

    private static function makeSignature(array $data, $secret): string
    {
        if (!is_string($secret) || trim($secret) === '') {
            return '';
        }

        unset($data['sign']);
        ksort($data, SORT_STRING);
        $parts = [];
        foreach ($data as $name => $value) {
            if ($value === null) {
                continue;
            }
            if (!is_scalar($value)) {
                return '';
            }
            $text = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
            if (trim($text) !== '') {
                $parts[] = $name . '=' . $text;
            }
        }
        $parts[] = 'secret=' . $secret;
        return md5(implode('&', $parts));
    }

    private static function verifySignature(array $data, $secret): bool
    {
        $signature = $data['sign'] ?? null;
        if (!is_string($signature) || !preg_match('/\A[0-9a-fA-F]{32}\z/', $signature)) {
            return false;
        }
        $expected = self::makeSignature($data, $secret);
        return $expected !== '' && hash_equals($expected, strtolower($signature));
    }

    private static function endpoint($base, $path): string
    {
        $base = is_string($base) ? trim($base) : '';
        if (!filter_var($base, FILTER_VALIDATE_URL)) {
            return '';
        }
        $parts = parse_url($base);
        if (empty($parts['host']) || empty($parts['scheme']) || isset($parts['user']) || isset($parts['pass'])
            || strtolower($parts['scheme']) !== 'https') {
            return '';
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path;
    }

    private static function merchantId($value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (!is_string($value) || !preg_match('/\A[0-9]+\z/', trim($value))) {
            return null;
        }
        $digits = ltrim(trim($value), '0');
        $id = (int) $digits;
        // 平台要求 JSON 整数，避免转换时超出本机整数范围。
        return $id > 0 && (string) $id === $digits ? $id : null;
    }

    private static function normalizePhone($value): string
    {
        if (!is_string($value) && !is_int($value)) {
            return '';
        }
        $phone = preg_replace('/[\s()-]+/', '', trim((string) $value));
        $phone = preg_replace('/\A(?:\+92|0092|92)(?=3[0-9]{9}\z)/', '0', $phone);
        return preg_match('/\A03[0-9]{9}\z/', $phone) ? $phone : '';
    }

    private static function formatAmount($value): string
    {
        $amount = self::decimalAmount($value);
        return $amount !== '' && $amount !== '0.00' ? $amount : '';
    }

    private static function sameAmount($left, $right): bool
    {
        $left = self::decimalAmount($left);
        return $left !== '' && $left === self::decimalAmount($right);
    }

    private static function decimalAmount($value): string
    {
        if (is_float($value)) {
            $value = json_encode($value);
        } elseif (is_int($value)) {
            $value = (string) $value;
        }
        if (!is_string($value) || !preg_match('/\A([0-9]+)(?:\.([0-9]+))?\z/', trim($value), $matches)) {
            return '';
        }
        $integer = ltrim($matches[1], '0');
        $fraction = rtrim($matches[2] ?? '', '0');
        if (strlen($fraction) > 2) {
            return '';
        }
        return ($integer === '' ? '0' : $integer) . '.' . str_pad($fraction, 2, '0');
    }
}
