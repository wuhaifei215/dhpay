<?php

// php api/Tests/NuPaPayIntegrationTest.php — 本地HTTP协议测试，无真实商户/订单。
namespace Pay\Controller {
    class PayController
    {
        protected $_site = 'https://merchant.example.test/';
        public function __construct() {}
        protected function orderadd($parameter)
        {
            return ['status' => 'success', 'orderid' => '202610240001', 'out_trade_id' => 'downstream-fixture',
                'mch_id' => $GLOBALS['testMerchant'], 'signkey' => 'fixture-key', 'amount' => '10000.00',
                'unlockdomain' => '', 'gateway' => $GLOBALS['mockUrl']];
        }
        protected function showmessage($message) { throw new \RuntimeException($message); }
        protected function verifyIpWhitelist($id, $orderid) { return $GLOBALS['testIpAllowed']; }
        protected function getClientIp() { return '127.0.0.1'; }
        protected function EditMoney($orderid, $code, $type, $ref = '')
        {
            $GLOBALS['credits']++;
            if (!$GLOBALS['testUpdateAllowed']) return false;
            $GLOBALS['db']['order']['pay_status'] = 1;
            return true;
        }
    }
    require dirname(__DIR__) . '/Application/Pay/Controller/NuPaPayIdrDanaController.class.php';
    require dirname(__DIR__) . '/Application/Pay/Controller/NuPaPayIdrQrisController.class.php';
    class TestDana extends NuPaPayIdrDanaController {
        public $payload = [];
        protected function readRequestData() { return $this->payload; }
    }
    class TestQris extends NuPaPayIdrQrisController {
        public $payload = [];
        protected function readRequestData() { return $this->payload; }
    }
}
namespace Payment\Controller {
    class PaymentController
    {
        public function __construct() {}
        protected function verifyNotifyIp($ip, $orderid) { return $GLOBALS['testIpAllowed']; }
        protected function getClientIp() { return '127.0.0.1'; }
        protected function changeStatus($id, $status, $return, $table = '')
        {
            $GLOBALS['payoutUpdates']++;
            if ($GLOBALS['testUpdateAllowed']) $GLOBALS['db']['wttklist']['status'] = $status === 2 ? 2 : 4;
        }
    }
    require dirname(__DIR__) . '/Application/Payment/Controller/NuPaPayIdrDFController.class.php';
    class TestPayout extends NuPaPayIdrDFController {
        public $payload = [];
        protected function readRequestData() { return $this->payload; }
    }
}
namespace {
    error_reporting(E_ALL);
    set_error_handler(function ($level, $message, $file, $line) {
        if (error_reporting() & $level) throw new \ErrorException($message, 0, $level, $file, $line);
        return false;
    });
    function I($name, $default = '', $filter = '') { return isset($GLOBALS['testInput'][$name]) ? $GLOBALS['testInput'][$name] : $default; }
    function C($name) { return $name === 'NOTIFY_DOMAIN' ? 'notify.example.test' : 'merchant.example.test'; }
    function log_place_order() {}
    function logApiAddReceipt() {}
    function logApiAddPayment() {}
    function logApiAddNotify() {}
    class FixtureModel {
        private $name;
        private $where = [];
        public function __construct($name) { $this->name = strtolower($name); }
        public function getRealTableName($date) { return 'fixture_' . $this->name . '_' . $date; }
        public function table($table) { return $this; }
        public function where($where) { $this->where = $where; return $this; }
        public function find() {
            $row = isset($GLOBALS['db'][$this->name]) ? $GLOBALS['db'][$this->name] : [];
            foreach ($this->where as $key => $value) {
                if (!isset($row[$key]) || (string)$row[$key] !== (string)$value) return [];
            }
            return $row;
        }
    }
    function D($name) { return new FixtureModel($name); }
    function M($name) { return new FixtureModel($name); }
    function check($condition, $message) {
        $GLOBALS['checks']++;
        if (!$condition) throw new \RuntimeException('FAILED: ' . $message);
    }
    function invokePrivate($object, $class, $method, array $args) {
        $reflection = new \ReflectionMethod($class, $method);
        $reflection->setAccessible(true);
        return $reflection->invokeArgs($object, $args);
    }
    function signedData(array $data) {
        unset($data['sign']);
        ksort($data, SORT_STRING);
        $pairs = [];
        foreach ($data as $key => $value) {
            if ($value === '' || $value === null) continue;
            $pairs[] = $key . '=' . (is_bool($value) ? ($value ? 'true' : 'false') : $value);
        }
        $data['sign'] = strtoupper(md5(implode('&', $pairs) . 'fixture-key'));
        return $data;
    }
    function childProcess(array $command) {
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        if (!is_resource($process)) throw new \RuntimeException('cannot start PHP child');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $code = proc_close($process);
        check($code === 0 && $error === '', 'payin child execution: ' . $error);
        return $output;
    }
    function payinOrder($code, $merchant = 'fixture') {
        return ['pay_orderid' => '202610240001', 'pay_tongdao' => $code, 'channel_id' => 1, 'memberid' => $merchant,
            'key' => 'fixture-key', 'pay_amount' => '10000.00', 'pay_status' => 0];
    }
    function captureNotify($controller, array $payload) {
        $controller->payload = $payload;
        ob_start();
        $controller->notifyurl();
        return ob_get_clean();
    }

    $GLOBALS['mockUrl'] = isset($argv[2]) ? $argv[2] : '';
    $GLOBALS['testMerchant'] = isset($argv[1]) && strpos($argv[1], 'qr-only') !== false ? 'qr-only' : 'fixture';
    if (isset($argv[4])) $GLOBALS['testMerchant'] = $argv[4];
    $payinExtends = ['real_name' => 'Fixture User', 'bank_number' => '081234567890', 'bank_name' => isset($argv[3]) ? $argv[3] : '9006'];
    if ($payinExtends['bank_name'] === '__missing__') unset($payinExtends['bank_name']);
    elseif ($payinExtends['bank_name'] === '__array__') $payinExtends['bank_name'] = ['invalid'];
    $GLOBALS['testInput'] = ['request.pay_orderid' => 'downstream-fixture', 'request.pay_productname' => 'Fixture',
        'request.pay_extends' => base64_encode(json_encode($payinExtends))];
    if (isset($argv[1]) && strpos($argv[1], 'payin-') === 0) {
        $controller = strpos($argv[1], 'dana') !== false ? new \Pay\Controller\NuPaPayIdrDanaController() : new \Pay\Controller\NuPaPayIdrQrisController();
        try {
            $controller->Pay(['userid' => 3]);
        } catch (\RuntimeException $exception) {
            echo json_encode(['status' => 'error', 'msg' => $exception->getMessage()]);
        }
        exit;
    }

    $GLOBALS['checks'] = 0;
    $GLOBALS['testIpAllowed'] = true;
    $GLOBALS['testUpdateAllowed'] = true;
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!$socket) throw new \RuntimeException($error);
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $GLOBALS['mockUrl'] = $mockUrl = 'http://' . $address;
    $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $router = __DIR__ . '/Fixtures/NuPaPayMockRouter.php';
    $server = proc_open([PHP_BINARY, '-S', $address, $router],
        [0 => ['pipe', 'r'], 1 => ['file', $nullDevice, 'a'], 2 => ['file', $nullDevice, 'a']], $serverPipes, dirname(__DIR__, 2));
    if (!is_resource($server)) throw new \RuntimeException('cannot start local fixture server');
    fclose($serverPipes[0]);
    try {
        $ready = false;
        for ($i = 0; $i < 100; $i++) {
            $probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.05);
            if ($probe) { fclose($probe); $ready = true; break; }
            usleep(20000);
        }
        check($ready, 'local fixture server ready');

        foreach (['dana' => '0403', 'qris' => '0407'] as $channel => $type) {
            $result = json_decode(childProcess([PHP_BINARY, __FILE__, 'payin-' . $channel, $mockUrl]), true);
            check(is_array($result) && $result['status'] === 'success', $channel . ' JSON/boolean/signature/fields');
            check($result['H5_url'] === 'https://cashier.example.test/' . $type && $result['amount'] === '10000.00', $channel . ' transaction type/currency units');
            foreach (['9002' => 'IDRBANK001', '9164' => 'IDRBANK019', 'IDRBANK156' => 'IDRBANK156', 'BANK BCA' => 'IDRBANK004'] as $bank => $expected) {
                $mapped = json_decode(childProcess([PHP_BINARY, __FILE__, 'payin-' . $channel, $mockUrl, (string)$bank, 'bank-check-' . $expected]), true);
                check($mapped['status'] === 'success', $channel . ' bank_name maps to signed bankCode: ' . $bank);
            }
            foreach (['__missing__', '__array__', 'unknown-bank', 'PAY', 'IDRBANK101'] as $bank) {
                $invalid = json_decode(childProcess([PHP_BINARY, __FILE__, 'payin-' . $channel, $mockUrl, $bank]), true);
                check($invalid['status'] === 'error' && $invalid['msg'] === '缺少或不支持pay_extends.bank_name中的银行编号',
                    $channel . ' rejects bank_name before submitting: ' . $bank);
            }
        }
        $result = json_decode(childProcess([PHP_BINARY, __FILE__, 'payin-qris-qr-only', $mockUrl]), true);
        check($result['status'] === 'success' && strpos($result['H5_url'], 'qrcode=000201%26test%3DQR%2F') !== false, 'QR-only fallback encodes QR data');

        $payout = new \Payment\Controller\TestPayout();
        $payoutClass = 'Payment\\Controller\\NuPaPayIdrDFController';
        $config = ['id' => 7, 'code' => 'NuPaPayIdrDF', 'mch_id' => 'fixture', 'signkey' => 'fixture-key',
            'exec_gateway' => $mockUrl . '/api/xd/paymentOrder', 'query_gateway' => '', 'serverreturn' => '',
            'appid' => '+6281234567890', 'appsecret' => 'fixture@example.test', 'notifyip' => '127.0.0.1'];
        $order = ['id' => 10, 'df_id' => 7, 'orderid' => 'O202610240001', 'out_trade_no' => 'fixture-downstream', 'money' => '10000.00',
            'bankname' => '9006', 'banknumber' => '0012345678', 'bankfullname' => 'Fixture User', 'type' => 'Bank', 'status' => 0, 'extends' => ''];

        foreach (['fixture' => 1, 'decline' => 3, 'invalid-json' => 1, 'http504' => 1, 'ambiguous' => 1] as $merchant => $expected) {
            $cfg = $config; $cfg['mch_id'] = $merchant;
            $result = $payout->PaymentExec($order, $cfg);
            check($result['status'] === $expected, 'payout submit status: ' . $merchant);
            if ($merchant === 'fixture') check($result['msg'] === '申请成功', 'payout fields/signature accepted by HTTP fixture');
        }
        $cfg = $config; $cfg['exec_gateway'] = 'http://127.0.0.1:1';
        check($payout->PaymentExec($order, $cfg)['status'] === 1, 'connection refusal must not permit duplicate payouts');
        $invalid = $order; $invalid['bankname'] = 'IDRBANK101';
        check($payout->PaymentExec($invalid, $config)['status'] === 3, 'reject bank absent from source list');
        $invalid = $order; $invalid['type'] = 'DANA';
        check($payout->PaymentExec($invalid, $config)['status'] === 3, 'reject undocumented wallet payout');
        $cfg = $config; $cfg['appid'] = ''; $cfg['appsecret'] = '';
        check($payout->PaymentExec($order, $cfg)['status'] === 0, 'missing contact details are not fabricated');
        $withContact = $order; $withContact['extends'] = json_encode(['phone' => '081234567890', 'email' => 'fixture@example.test']);
        check($payout->PaymentExec($withContact, $cfg)['msg'] === '申请成功', 'persisted JSON extends phone/email');
        $withContact['extends'] = json_encode(['phone' => '081234567890', 'email' => ['invalid']]);
        check($payout->PaymentExec($withContact, $cfg)['status'] === 0, 'reject nonscalar email without PHP warning');
        $invalid = $order; $invalid['money'] = '10000.009';
        check($payout->PaymentExec($invalid, $config)['status'] === 0, 'reject fractional cents instead of silently rounding payout');

        $bankProperty = new \ReflectionProperty($payoutClass, 'bankCodes'); $bankProperty->setAccessible(true);
        $banks = $bankProperty->getValue($payout);
        check(count($banks) === 245, 'all 245 upstream bank codes loaded');
        foreach ($banks as $code => $description) check(invokePrivate($payout, $payoutClass, 'resolveBankCode', [$code]) === $code, 'raw bank code ' . $code);
        foreach (['9006' => 'IDRBANK004', '9002' => 'IDRBANK001', '9001' => 'IDRBANK002', '9164' => 'IDRBANK019', '9089' => 'IDRBANK156'] as $code => $expected) {
            check(invokePrivate($payout, $payoutClass, 'resolveBankCode', [$code]) === $expected, 'external bank mapping ' . $code);
        }
        $mapProperty = new \ReflectionProperty($payoutClass, 'bankCodeMap'); $mapProperty->setAccessible(true);
        foreach ($mapProperty->getValue($payout) as $code => $target) check(isset($banks[$target]), 'local mapping target is supported ' . $code);
        check(invokePrivate($payout, $payoutClass, 'resolveBankCode', ['PAY']) === '', 'PAY is not a bank destination');

        foreach (['fixture' => 2, 'state1' => 3, 'state2' => 1, 'state3' => 7, 'state8' => 7, 'bad-sign' => 7,
            'amount-mismatch' => 7, 'wrong-order' => 7, 'wrong-merchant' => 7] as $merchant => $expected) {
            $cfg = $config; $cfg['mch_id'] = $merchant;
            check($payout->PaymentQuery($order, $cfg)['status'] === $expected, 'payout query signed result: ' . $merchant);
        }
        check($payout->queryBalance2($config)['balance'] === '1000.00', 'balance original IDR units');
        $cfg = $config; $cfg['mch_id'] = 'zero';
        check($payout->queryBalance2($cfg)['resultCode'] === '0' && $payout->queryBalance2($cfg)['balance'] === 0, 'zero balance is valid');

        foreach (['Dana', 'Qris'] as $channel) {
            $code = 'NuPaPayIdr' . $channel; $class = 'Pay\\Controller\\' . $code . 'Controller';
            $controller = $channel === 'Dana' ? new \Pay\Controller\TestDana() : new \Pay\Controller\TestQris();
            $GLOBALS['db'] = ['order' => payinOrder($code), 'channel' => ['id' => 1, 'gateway' => $mockUrl]];
            $GLOBALS['credits'] = 0;
            $data = signedData(['merchOrderNo' => '202610240001', 'merchNo' => 'fixture', 'orderState' => 0, 'amount' => '999.00', 'upi' => '', 'refNo' => 'fixture-ref']);
            check(captureNotify($controller, ['code' => 0, 'data' => $data]) === 'success' && $GLOBALS['credits'] === 1, $channel . ' callback ignores amount mismatch as requested');
            check(captureNotify($controller, ['code' => 0, 'data' => $data]) === 'success' && $GLOBALS['credits'] === 1, $channel . ' duplicate callback is idempotent');
            $GLOBALS['db']['order'] = payinOrder($code); $GLOBALS['credits'] = 0;
            $changed = $data; $changed['orderState'] = '8'; $changed['realPrice'] = '8000.00'; $changed = signedData($changed);
            check(captureNotify($controller, ['code' => 0, 'data' => $changed]) === 'success' && $GLOBALS['credits'] === 1, $channel . ' changed amount state8 accepted');
            $GLOBALS['db']['order'] = payinOrder($code); $GLOBALS['credits'] = 0;
            $bad = $data; $bad['sign'] = str_repeat('0', 32);
            check(captureNotify($controller, ['code' => 0, 'data' => $bad]) === 'fail' && $GLOBALS['credits'] === 0, $channel . ' signature rejection');
            $bad = $data; $bad['merchNo'] = 'other'; $bad = signedData($bad);
            check(captureNotify($controller, ['code' => 0, 'data' => $bad]) === 'fail', $channel . ' merchant rejection');
            $bad = $data; $bad['orderState'] = '1'; $bad = signedData($bad);
            check(captureNotify($controller, ['code' => 0, 'data' => $bad]) === 'success' && $GLOBALS['credits'] === 0, $channel . ' failed payment does not credit');
            $GLOBALS['testIpAllowed'] = false;
            check(captureNotify($controller, ['code' => 0, 'data' => $data]) === 'fail', $channel . ' IP rejection');
            $GLOBALS['testIpAllowed'] = true; $GLOBALS['testUpdateAllowed'] = false;
            check(captureNotify($controller, ['code' => 0, 'data' => $data]) === 'fail', $channel . ' failed settlement requests retry');
            $GLOBALS['testUpdateAllowed'] = true;
            $GLOBALS['db']['order']['pay_tongdao'] = 'other';
            check(captureNotify($controller, ['code' => 0, 'data' => $data]) === 'fail', $channel . ' channel ownership');

            foreach (['fixture' => 1, 'state8' => 1, 'state1' => false, 'state2' => false, 'bad-sign' => false, 'wrong-order' => false] as $merchant => $expected) {
                $GLOBALS['db']['order'] = payinOrder($code, $merchant);
                $value = $controller->queryOrder('202610240001', 'unused', 'unused');
                check($expected ? $value === 1 : is_string($value), $channel . ' payin query ' . $merchant);
            }
            $actual = invokePrivate($controller, $class, 'sign', [['z' => 0, 'isCashier' => false, 'notify' => true], 'fixture-key']);
            check($actual === strtoupper(md5('isCashier=false&notify=true&z=0fixture-key')), $channel . ' boolean and zero canonical signing');
        }

        $GLOBALS['db'] = ['wttklist' => $order, 'pay_for_another' => $config];
        $GLOBALS['payoutUpdates'] = 0;
        $data = signedData(['merchOrderNo' => $order['orderid'], 'merchNo' => 'fixture', 'amount' => '10000.00', 'orderState' => '0', 'msg' => '', 'refNo' => 'fixture-ref']);
        check(captureNotify($payout, ['code' => 0, 'data' => $data]) === 'success' && $GLOBALS['payoutUpdates'] === 1, 'payout success callback');
        check(captureNotify($payout, ['code' => 0, 'data' => $data]) === 'success' && $GLOBALS['payoutUpdates'] === 1, 'payout duplicate callback');
        $failed = $data; $failed['orderState'] = '1'; $failed['msg'] = 'rejected'; $failed = signedData($failed);
        check(captureNotify($payout, ['code' => 0, 'data' => $failed]) === 'fail' && $GLOBALS['payoutUpdates'] === 1, 'conflicting terminal payout cannot refund');
        $GLOBALS['db']['wttklist'] = $order;
        check(captureNotify($payout, ['code' => 0, 'data' => $failed]) === 'success' && $GLOBALS['db']['wttklist']['status'] === 4, 'payout failure callback mapped to existing refund flow');
        $GLOBALS['db']['wttklist'] = $order;
        $bad = $data; $bad['amount'] = '1.00'; $bad = signedData($bad);
        check(captureNotify($payout, ['code' => 0, 'data' => $bad]) === 'fail', 'payout amount verification retained');
        $bad = $data; $bad['sign'] = str_repeat('0', 32);
        check(captureNotify($payout, ['code' => 0, 'data' => $bad]) === 'fail', 'payout bad signature rejection');
        $bad = $data; $bad['orderState'] = '3'; $bad = signedData($bad);
        check(captureNotify($payout, ['code' => 0, 'data' => $bad]) === 'fail' && $GLOBALS['db']['wttklist']['status'] === 0, 'reversal remains for reconciliation');
        $GLOBALS['testUpdateAllowed'] = false;
        check(captureNotify($payout, ['code' => 0, 'data' => $data]) === 'fail', 'payout failed update requests retry');
        $GLOBALS['testUpdateAllowed'] = true;
        $GLOBALS['testIpAllowed'] = false;
        check(captureNotify($payout, ['code' => 0, 'data' => $data]) === 'fail', 'payout IP rejection');
        $GLOBALS['testIpAllowed'] = true;
        check(captureNotify($payout, []) === 'fail', 'malformed callback rejected');
        echo 'OK (' . $GLOBALS['checks'] . " checks; local HTTP fixture only)\n";
    } finally {
        proc_terminate($server);
        proc_close($server);
    }
}
