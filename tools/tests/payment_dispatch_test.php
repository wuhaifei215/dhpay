<?php

namespace Payment\Controller;

if (PHP_SAPI !== 'cli') {
    exit;
}

// 使用真实的 ThinkPHP 分发器和模块钩子，模拟通道，避免访问数据库和上游。
class ProbeController
{
    public function __construct()
    {
        echo 'init ';
    }

    public function submit()
    {
        echo R('Payment/Probe/PaymentExec', [['id' => 1], ['code' => 'Probe']]);
    }

    public function PaymentExec($order = [], $channel = [])
    {
        return $order['id'] . '-' . $channel['code'];
    }

    public function notifyurl()
    {
        echo 'callback';
    }
}

$sites = ['api', 'glht', 'open', 'user'];
$cases = [
    'direct'   => ['GET', 'PaymentExec', '[403]'],
    'mixed'    => ['POST', 'pAyMeNtExEc', '[403]'],
    'alias'    => ['POST', 'mapped', '[403]'],
    'internal' => ['POST', 'submit', 'init init 1-Probe[200]'],
    'callback' => ['POST', 'notifyurl', 'init callback[200]'],
];

// 每次分发都会定义请求常量，且拒绝请求时会 exit，故每个用例运行在独立进程中。
if ($argc === 1) {
    foreach ($sites as $site) {
        foreach ($cases as $name => $case) {
            $output = [];
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . " $site $name 2>&1", $output, $status);
            if ($status !== 0 || $output !== [$case[2]]) {
                fwrite(STDERR, "$site/$name failed: " . implode("\n", $output) . PHP_EOL);
                exit(1);
            }
        }
        echo "$site OK" . PHP_EOL;
    }
    exit;
}

if ($argc !== 3 || !in_array($argv[1], $sites, true) || !isset($cases[$argv[2]])) {
    exit(1);
}
[$method, $action] = $cases[$argv[2]];
$root = dirname(__DIR__, 2);
$sitePath = $root . '/' . $argv[1];
define('THINK_PATH', $sitePath . '/core/');
define('APP_PATH', $sitePath . '/Application/');
define('COMMON_PATH', APP_PATH . 'Common/');
define('APP_MODE', 'common');
define('APP_DEBUG', $argv[1] !== 'open');
define('MEMORY_LIMIT_ON', false);
define('APP_STATUS', '');
define('IS_CLI', false);
define('TEMP_PATH', sys_get_temp_dir() . '/');
define('CACHE_PATH', TEMP_PATH);
define('LOG_PATH', TEMP_PATH);
define('CONF_EXT', '.php');
define('CONF_PARSE', '');
define('URL_COMPAT', 3);
define('URL_REWRITE', 2);
define('_PHP_FILE_', '/index.php');

require $root . '/shared/InjectionSecurity.php';
require THINK_PATH . 'Common/functions.php';
require THINK_PATH . 'Library/Think/Think.class.php';
require THINK_PATH . 'Library/Think/Hook.class.php';
require THINK_PATH . 'Library/Think/Dispatcher.class.php';
require THINK_PATH . 'Library/Think/App.class.php';
C(require THINK_PATH . 'Conf/convention.php');
C('SHOW_PAGE_TRACE', true);
C('URL_CASE_INSENSITIVE', false);
C('URL_PATHINFO_DEPR', '_');
C('URL_ACTION_MAP', ['probe' => ['mapped' => 'PaymentExec']]);

$_SERVER['REQUEST_METHOD'] = $method;
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['PATH_INFO'] = '';
$_GET = ['m' => 'Payment', 'c' => 'Probe'];
if ($argv[2] === 'mixed') {
    $_POST['a'] = $action;
} elseif ($argv[2] === 'direct') {
    $_GET['a'] = $action;
} else {
    $_GET = [];
    $_SERVER['PATH_INFO'] = 'Payment_Probe_' . $action;
}

http_response_code(200);
register_shutdown_function(function () {
    echo '[' . http_response_code() . ']';
});
\Think\App::init();
\Think\App::exec();
