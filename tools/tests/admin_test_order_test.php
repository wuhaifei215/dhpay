<?php
// CLI only. Exercise real templates and API signature verification without a database or network.
namespace Think {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
    class Controller {}
}
namespace Common\Service {
    function M($table)
    {
        \ensure($table === 'Member', 'Unexpected table');
        return new class {
            public function where($where)
            {
                \ensure($where === ['id' => 2], 'Unexpected test merchant');
                return $this;
            }
            public function getField($field)
            {
                \ensure($field === 'apikey', 'Unexpected merchant field');
                return 'fixture-key';
            }
        };
    }
}
namespace Admin\Controller {
    class BaseController
    {
        public $response;
        protected function ajaxReturn($data, $type) { $this->response = $data; }
    }
}
namespace {
    use Common\Service\TestOrder;

    function ensure($ok, $message)
    {
        if (!$ok) {
            throw new RuntimeException($message);
        }
    }

    $root = dirname(__DIR__, 2);
    define('THINK_PATH', $root . '/glht/core/');
    define('APP_PATH', $root . '/glht/Application/');
    define('TEMP_PATH', sys_get_temp_dir() . '/');
    define('MODULE_NAME', 'Admin');
    define('CONTROLLER_NAME', 'TestOrder');
    define('ACTION_NAME', 'payin');
    define('IS_ROOT', true);
    define('IS_GET', false);
    define('IS_POST', true);
    define('UID', 10);
    define('APP_DEBUG', false);
    define('IS_CLI', true);
    define('MODULE_PATHINFO_DEPR', '_');
    define('__APP__', '');
    define('CONTROLLER_PATH', '');
    define('EXT', '.class.php');
    require_once $root . '/shared/InjectionSecurity.php';
    require THINK_PATH . 'Common/functions.php';
    require APP_PATH . 'Common/Common/function.php';
    C(require THINK_PATH . 'Conf/convention.php');
    C([
        'API_DOMAIN' => 'api.example.invalid', 'DOMAIN' => 'admin.example.invalid',
        'TMPL_L_DELIM' => '<{', 'TMPL_R_DELIM' => '}>', 'URL_MODEL' => 2,
        'URL_MODULE_MAP' => ['control' => 'admin'], 'URL_PATHINFO_DEPR' => '_',
        'URL_CASE_INSENSITIVE' => false, 'DEFAULT_FILTER' => 'strip_tags,htmlspecialchars',
    ]);
    foreach (['Think', 'Hook', 'Template', 'Template/TagLib', 'Template/TagLib/Cx'] as $class) {
        require THINK_PATH . 'Library/Think/' . $class . '.class.php';
    }
    require APP_PATH . 'Common/Service/TestOrder.class.php';
    require APP_PATH . 'Admin/Controller/TestOrderController.class.php';
    require $root . '/api/Application/Pay/Controller/PayController.class.php';
    require $root . '/api/Application/Payment/Controller/CreateDFController.class.php';
    class PayinProbe extends \Pay\Controller\PayController
    {
        public function __construct() { $this->merchants = ['apikey' => 'fixture-key']; }
        public function valid() { return $this->verify(); }
    }
    class PayoutProbe extends \Payment\Controller\CreateDFController
    {
        public function __construct() { $this->merchants = ['apikey' => 'fixture-key']; }
        public function valid()
        {
            $this->pay_md5sign = $_POST['pay_md5sign'];
            return $this->verify($_POST);
        }
    }

    class FormProbe extends \Think\Template
    {
        public function render($view, $data)
        {
            $file = tempnam(TEMP_PATH, 'order');
            try {
                $compiled = $this->compiler(file_get_contents(APP_PATH . 'Admin/View/' . $view . '.html'));
                file_put_contents($file, $compiled);
                extract($data);
                ob_start();
                include $file;
                return ob_get_clean();
            } finally {
                unlink($file);
            }
        }
    }

    $view = new FormProbe();
    $menu = $view->render('Index/left-nav', ['navmenus' => []]);
    $admin = new \Admin\Controller\TestOrderController();
    $_SERVER['REMOTE_ADDR'] = '192.0.2.1';
    foreach (['payin', 'payout'] as $action) {
        $payout = $action === 'payout';
        $channels = TestOrder::channels($payout);
        $probe = $payout ? new PayoutProbe() : new PayinProbe();
        $api = $payout ? 'Payment/Controller/CreateDF' : 'Pay/Controller/Create';
        $source = file_get_contents($root . '/api/Application/' . $api . 'Controller.class.php');
        ensure(strpos($menu, 'control_TestOrder_' . $action . '.html') !== false, 'Menu ' . $action);
        $html = $view->render('TestOrder/form', [
            'channels' => $channels, 'merchant' => TestOrder::MEMBER, 'payout' => $payout,
            'orderToken' => 'example', 'title' => 'test', 'notifyUrl' => TestOrder::notifyUrl(), 'sitename' => 'demo',
        ]);
        ensure(substr_count($html, '<option ') === count($channels), 'Channel list');
        ensure((strpos($html, 'name="cardnumber"') !== false) === $payout, 'Payment fields');
        ensure(strpos($html, '<{') === false && strpos($html, 'fixture-key') === false, 'Unsafe template');
        foreach ($channels as $code => [$currency, $route]) {
            $input = [
                'bankcode' => (string) $code, 'amount' => '12.30', 'accountname' => '测试用户',
                'cardnumber' => '000001', 'type' => 'Bank', 'bankname' => 'JAZZCASH', 'subbranch' => 'A',
                'cnic' => 'demo', 'phone' => '000', 'extends' => '{"phone":"000"}',
                'real_name' => 'demo', 'bank_number' => '001', 'bank_name' => 'example',
                'mchid' => '99999', 'notifyurl' => 'https://other.invalid/', 'pay_memberid' => '99999',
                'confirmed' => '1', 'order_token' => 'test-token', 'apikey' => 'untrusted',
            ];
            $out = TestOrder::prepare($input, $payout);
            $expected = 'https://api.example.invalid/' . ($payout ? 'Payment_CreateDF_' : 'Pay_Create_');
            ensure($out['url'] === $expected . $action . $route . '.html', 'API URL');
            ensure(preg_match('/^\s*public function ' . $action . $route . '\(/m', $source), 'Missing API');
            $_POST = $_REQUEST = $out['fields'];
            ensure(($_POST['mchid'] ?? $_POST['pay_memberid']) === '10002', 'Merchant');
            ensure(($_POST['notifyurl'] ?? $_POST['pay_notifyurl']) === TestOrder::notifyUrl(), 'Callback');
            ensure(!array_intersect(['order_token','confirmed','apikey','__hash__'], array_keys($_POST)), 'Private fields');
            ensure(strpos(json_encode($out), 'fixture-key') === false, 'Merchant key');
            ensure($probe->valid(), 'Signature ' . $code);
            $_POST[$payout ? 'money' : 'pay_amount'] = '1';
            $_REQUEST = $_POST;
            ensure(!$probe->valid(), 'Modified amount');
        }
        foreach ([['amount' => '0'], ['bankcode' => 'unknown'], ['amount' => '-1'], ['amount' => []]] as $invalid) {
            try {
                TestOrder::prepare($invalid + $input, $payout);
                throw new RuntimeException('Invalid input accepted');
            } catch (InvalidArgumentException $expected) {}
        }
        if ($payout) {
            try {
                TestOrder::prepare(['cardnumber' => ''] + $input, true);
                throw new RuntimeException('Missing account accepted');
            } catch (InvalidArgumentException $expected) {}
        }
        $_POST = $input;
        $slot = 'test_order_' . UID . '_' . $action;
        $admin->$action();
        ensure(isset($admin->response['error']), 'Missing session token');
        session($slot, ['value' => 'test-token', 'expires' => time() - 10]);
        $admin->$action();
        ensure(isset($admin->response['error']), 'Expired token');
        session($slot, ['value' => 'test-token', 'expires' => time() + 30]);
        unset($_POST['confirmed']);
        $admin->$action();
        ensure(isset($admin->response['error']), 'Missing confirmation');
        $_POST['order_token'] = $admin->response['token'];
        $_POST['confirmed'] = '1';
        $admin->$action();
        ensure(isset($admin->response['fields']), 'Admin submission');
        $admin->$action();
        ensure(isset($admin->response['error']), 'Replay');
        $counts[] = $action . ' ' . count($channels);
    }
    $data = [
        'memberid' => '10002', 'orderid' => 'demo', 'amount' => '12.30', 'datetime' => '20260101000000',
        'transaction_id' => 'example', 'returncode' => '00', 'msg' => '支付成功',
    ];
    $data['sign'] = createSign('fixture-key', $data);
    ensure(TestOrder::validReceipt($data), 'Signed receipt');
    $other = ['memberid' => '10003'] + $data;
    ensure(!TestOrder::validReceipt($other), 'Wrong merchant');
    $data['amount'] = '0';
    ensure(!TestOrder::validReceipt($data), 'Modified receipt');
    echo implode(', ', $counts) . ", admin forms, tokens and receipts OK\n";
}
