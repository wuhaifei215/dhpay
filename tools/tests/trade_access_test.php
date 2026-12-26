<?php
// CLI only. Use real controller actions and signing code, with no framework or database.
namespace Think {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
    class Controller {}
}

namespace User\Controller {
    class BaseController
    {
        protected function ajaxReturn($data, $type)
        {
            return [$type, $data];
        }
    }
}

namespace Payment\Controller {
    const ALLOWED = '192.0.2.10';
    const OTHER = '192.0.2.20';

    class QueryReached extends \Exception {}
    class Rejected extends \Exception {}

    function D($name)
    {
        if ($name === 'Wttklist') {
            throw new QueryReached();
        }
        if ($name !== 'Member') {
            throw new \UnexpectedValueException($name);
        }
        return new class {
            public function where($where) { return $this; }
            public function find()
            {
                return [
                    'df_api' => 1, 'df_ip' => ALLOWED, 'df_domain' => '',
                    'country_id' => $GLOBALS['country'], 'apikey' => 'test-only',
                ];
            }
        };
    }

    function I($key) { return $_POST[explode('.', $key)[1]]; }
    function getHttpReferer() { return 'https://example.invalid'; }
    function getHost($url) { return 'example.invalid'; }
    function gethostbyname($host) { return ALLOWED; }
    function checkDfIp($ip, $allowed)
    {
        $GLOBALS['checkedIps'][] = $ip;
        return $ip === $allowed;
    }

    function ensure($ok, $message)
    {
        if (!$ok) {
            throw new \RuntimeException($message);
        }
    }

    $root = dirname(__DIR__, 2);
    $files = glob($root . '/*/Application/Payment*/Controller/TradeController.class.php');
    ensure(count($files) > 0, 'No trade controllers found');
    foreach (['glht', 'user'] as $site) {
        $files[] = $root . '/' . $site . '/Application/User/Controller/LoginController.class.php';
    }
    if ($argc === 1) {
        // Each site defines the same class names, so run them in separate processes.
        foreach ($files as $i => $file) {
            passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $i, $status);
            ensure($status === 0, $file);
        }
        exit;
    }

    $file = $files[(int) $argv[1]];
    if (basename($file) === 'LoginController.class.php') {
        require $file;
        $controller = (new \ReflectionClass(\User\Controller\LoginController::class))->newInstanceWithoutConstructor();
        foreach (['checkuser', 'checkemail'] as $method) {
            foreach (['', 'test', 'test@example.invalid'] as $value) {
                $_POST = ['email' => $value, 'username' => $value];
                http_response_code(200);
                $result = $controller->$method();
                ensure(http_response_code() === 403 && $result === ['JSON', ['valid' => false]], $method);
            }
        }
        echo basename(dirname($file, 4)) . ": checkuser/checkemail OK\n";
        exit;
    }

    require dirname($file) . '/CreateDFController.class.php';
    require $file;
    class Probe extends TradeController
    {
        public function __construct() { $this->memberid = 10001; }
        protected function showmessage($msg = '', $fields = [])
        {
            ensure($fields === [], 'Unexpected error details');
            throw new Rejected($msg);
        }

        public function signQuery()
        {
            $request = $_POST;
            unset($request['pay_md5sign']);
            if (!property_exists(CreateDFController::class, 'currency')) {
                unset($request['currency']);
            }
            return $this->createSign('test-only', $request);
        }
    }

    $probe = new Probe();
    $currencies = [
        'balanceMXN' => [2, 'MXN'], 'balancePAK' => [3, 'PKR'], 'balanceIND' => [4, 'INR'],
        'balanceVN' => [5, 'VND'], 'balanceBD' => [6, 'BDT'],
    ];
    $actions = preg_grep('/^(query|balance\w*|voucher\w*)$/', get_class_methods(TradeController::class));
    ensure(in_array('query', $actions, true), 'Missing query');
    foreach ($actions as $action) {
        [$country, $currency] = $currencies[$action] ?? [1, 'PKR'];
        $_POST = [
            'mchid' => 10001, 'out_trade_no' => 'test-order', 'datetime' => '2026-01-01',
            'currency' => $currency, 'pay_md5sign' => 'bad-signature',
        ];
        foreach ([OTHER, '', 'invalid', null, ALLOWED] as $remote) {
            $checkedIps = [];
            $_SERVER['HTTP_X_FORWARDED_FOR'] = $remote === ALLOWED ? OTHER : ALLOWED;
            $_SERVER['REMOTE_ADDR'] = $remote;
            if ($remote === null) {
                unset($_SERVER['REMOTE_ADDR']);
            }
            try {
                $probe->$action();
                throw new \RuntimeException('Unexpected success');
            } catch (Rejected $error) {
                $msg = $error->getMessage();
                if ($remote === ALLOWED) {
                    $expected = ($checkedIps[0] ?? null) === ALLOWED && in_array($msg, ['sign error', '签名验证失败'], true);
                } elseif ($remote === OTHER) {
                    $expected = $checkedIps === [OTHER] && strpos($msg, 'IP') !== false;
                } else {
                    $expected = $checkedIps === [] && in_array($msg, ['Invalid request IP', '请求IP地址无效！'], true);
                }
                ensure($expected, $action . ' failed: ' . $msg);
            }
        }
        if ($action === 'query') {
            $_POST['pay_md5sign'] = $probe->signQuery();
            try {
                $probe->query();
                throw new \RuntimeException('Expected order lookup');
            } catch (QueryReached $ok) {
                // Valid signature and allowed peer must reach the order lookup.
            }
        }
    }

    echo basename(dirname($file, 4)) . ': ' . count($actions) . " trade actions OK\n";
}
