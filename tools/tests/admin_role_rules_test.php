<?php
// 使用内存中的角色记录运行控制器、模型和权限页面，不连接数据库。
namespace Think {
    if (PHP_SAPI !== 'cli') exit;
    class Model
    {
        public $rules = '';
        public $truncate = false;
        public $fail = false;
        private $before;
        private $where;
        public function where($where) { $this->where = $where; return $this; }
        public function find()
        {
            return $this->where['id'] === 3 ? ['id' => 3, 'rules' => $this->rules] : null;
        }
        public function startTrans() { $this->before = $this->rules; }
        public function rollback() { $this->rules = $this->before; }
        public function commit() { return true; }
        public function save($data)
        {
            if ($this->fail) throw new \RuntimeException('write failed');
            if ($this->where !== ['id' => 3, 'status' => 1, 'rules' => $this->rules]) return 0;
            $this->rules = $this->truncate ? substr($data['rules'], 0, 1) : $data['rules'];
            return (int) ($this->before !== $this->rules);
        }
        public function lock($lock) { return $this; }
        public function getField($field) { return $this->rules; }
    }
}
namespace Org\Net {
    class UserLogService { public static function HTwrite(...$args) {} }
}
namespace Admin\Controller {
    class BaseController
    {
        public $values = ['sitename' => 'demo'];
        public function __construct() {}
        protected function assign($key, $value) { $this->values[$key] = $value; }
        protected function display() { return $this->values; }
        protected function ajaxReturn($result) { return $result; }
        protected function error($message) { throw new \RuntimeException($message); }
    }
    function D($model)
    {
        if ($model === 'AdminAuthGroup') return $GLOBALS['groups'];
        if ($model !== 'AdminMenu') throw new \RuntimeException('Unexpected model');
        return new class {
            public function selectAllMenu($type)
            {
                return [
                    ['id' => 4, 'pid' => 0, 'title' => '管理'],
                    ['id' => 5, 'pid' => 4, 'title' => '查看'],
                    ['id' => 6, 'pid' => 5, 'title' => '操作'],
                ];
            }
        };
    }
}
namespace {
    function checkRule($condition, $message)
    {
        if (!$condition) throw new RuntimeException($message);
    }
    $root = dirname(__DIR__, 2);
    define('THINK_PATH', $root . '/glht/core/');
    define('APP_PATH', $root . '/glht/Application/');
    define('TEMP_PATH', sys_get_temp_dir() . '/');
    define('MODULE_NAME', 'Admin');
    define('CONTROLLER_NAME', 'Auth');
    define('ACTION_NAME', 'ruleGroup');
    define('UID', 10);
    define('IS_POST', $argc === 1);
    define('APP_DEBUG', false);
    define('IS_CLI', true);
    define('MODULE_PATHINFO_DEPR', '_');
    define('__APP__', '');
    define('CONTROLLER_PATH', '');
    define('EXT', '.class.php');
    require_once $root . '/shared/InjectionSecurity.php';
    require THINK_PATH . 'Common/functions.php';
    require APP_PATH . 'Admin/Common/function.php';
    require APP_PATH . 'Admin/Model/BaseModel.class.php';
    require APP_PATH . 'Admin/Model/AdminAuthGroupModel.class.php';
    require APP_PATH . 'Admin/Controller/AuthController.class.php';
    C(require THINK_PATH . 'Conf/convention.php');
    C(['TMPL_L_DELIM' => '<{', 'TMPL_R_DELIM' => '}>', 'URL_MODEL' => 2,
        'URL_MODULE_MAP' => ['control' => 'admin'], 'URL_PATHINFO_DEPR' => '_', 'URL_CASE_INSENSITIVE' => false]);
    $groups = new \Admin\Model\AdminAuthGroupModel();
    $auth = new \Admin\Controller\AuthController();
    $slot = 'role_rules_10_3';
    if (!IS_POST) {
        foreach (['Think', 'Hook', 'Template', 'Template/TagLib', 'Template/TagLib/Cx'] as $class) {
            require THINK_PATH . 'Library/Think/' . $class . '.class.php';
        }
        $view = new class extends \Think\Template {
            public function render($data)
            {
                $file = tempnam(TEMP_PATH, 'role');
                try {
                    $code = $this->compiler(file_get_contents(APP_PATH . 'Admin/View/Auth/ruleGroup.html'));
                    file_put_contents($file, $code);
                    extract($data);
                    ob_start();
                    include $file;
                    return ob_get_clean();
                } finally {
                    unlink($file);
                }
            }
        };
        $_GET = ['roleid' => '3'];
        foreach (['' => 0, '4,5' => 2] as $rules => $count) {
            $groups->rules = $rules;
            $html = $view->render($auth->ruleGroup());
            checkRule(substr_count($html, 'name="menu[') === 3, 'Menu tree');
            checkRule(substr_count($html, ' checked') === $count, 'Checked permissions');
            checkRule(strpos($html, session($slot)['token']) !== false, 'Form token');
        }
        exit;
    }
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' get', $status);
    checkRule($status === 0, 'Role form');
    function submitRules(array $menu, array $overrides = [])
    {
        global $auth, $slot, $groups;
        session($slot, ['token' => 'fixture', 'rules' => $groups->rules]);
        $_POST = $overrides + ['roleid' => '3', 'rules_token' => 'fixture', 'rule_count' => (string) count($menu)];
        if ($menu) $_POST['menu'] = $menu;
        return $auth->ruleGroup()['status'] === 1;
    }
    checkRule(submitRules(['4','5','5']) && $groups->rules === '4,5', 'Save unique IDs');
    checkRule($auth->ruleGroup()['status'] === 0, 'Replay');
    checkRule(submitRules(['4','5']), 'Unchanged');
    checkRule(!submitRules(['4'], ['rules_token' => 'bad']), 'Invalid token');
    checkRule(!submitRules(['4'], ['roleid' => '9']), 'Missing role');
    checkRule(!submitRules(['4'], ['rule_count' => '2']), 'Incomplete submission');
    checkRule(!submitRules(['9']) && !submitRules([['4']]) && !submitRules(['4,5']), 'Invalid selection');
    checkRule(!submitRules([]) && $groups->rules === '4,5', 'Accidental clear');
    $groups->truncate = true;
    checkRule(!submitRules(['4','6']) && $groups->rules === '4,5', 'Truncation rollback');
    $groups->truncate = false;
    $groups->fail = true;
    checkRule(!submitRules(['4']) && $groups->rules === '4,5', 'Database error');
    $groups->fail = false;
    checkRule(!$groups->addAuthRule('6', 3, '4') && $groups->rules === '4,5', 'Concurrent edit');
    checkRule(submitRules(['4']) && $groups->rules === '4', 'Revoke one');
    checkRule(submitRules([], ['clear_rules' => '1']) && $groups->rules === '', 'Confirmed clear');
    echo "Role permissions OK\n";
}
