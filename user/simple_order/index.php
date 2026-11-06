<?php
session_start();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/order_common.php';
$config = require __DIR__ . '/order_config.php';
if (empty($_SESSION['simple_order_token'])) {
    $_SESSION['simple_order_token'] = bin2hex(random_bytes(24));
}
$error = '';
$result = null;
$params = null;
$type = 'collect';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!isset($_POST['token']) || !is_string($_POST['token']) || !hash_equals($_SESSION['simple_order_token'], $_POST['token'])) {
            throw new Exception('页面已过期或订单已提交，请重新操作。');
        }
        $type = isset($_POST['type']) && is_string($_POST['type']) ? $_POST['type'] : '';
        $params = simple_order_params($type, $_POST, $config);
        // 消耗一次性令牌，防止刷新或重复点击再次发单；网络异常不自动重试。
        $_SESSION['simple_order_token'] = bin2hex(random_bytes(24));
        session_write_close();
        $result = simple_order_send($config['base_url'] . '/api/' . $type, $params);
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}
function order_escape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function order_value($field, $formType) {
    return isset($_POST['type'], $_POST[$field]) && $_POST['type'] === $formType && is_string($_POST[$field]) ? order_escape($_POST[$field]) : '';
}
function order_web_url($value) { return is_string($value) && filter_var($value, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $value); }
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>代收 / 代付下单</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f5f9;color:#243247;font:15px/1.6 system-ui,"Microsoft YaHei",sans-serif}main{max-width:1000px;margin:40px auto;padding:0 20px}h1{font-size:26px}h2{margin-top:0;font-size:21px}.muted{color:#6b7280}.forms{display:grid;grid-template-columns:1fr 1fr;gap:24px}.card{background:white;padding:26px;border:1px solid #e1e6ef;border-radius:12px;margin-bottom:24px}label{display:block;margin:14px 0 5px}input{width:100%;border:1px solid #cbd3df;border-radius:6px;padding:11px;font:inherit}button,.link{display:inline-block;background:#2563eb;color:white;border:0;border-radius:6px;padding:11px 22px;font:inherit;margin-top:22px;cursor:pointer}button:disabled{opacity:.6;cursor:wait}.error{background:#fff1f2;color:#a31830;padding:16px;border-radius:8px;margin-bottom:20px}.success{color:#12734c}pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#f4f6fa;padding:16px}a{overflow-wrap:anywhere}.result{overflow-wrap:anywhere}@media(max-width:650px){.forms{grid-template-columns:1fr}main{margin:20px auto}}
</style>
</head>
<body><main>
<h1>代收 / 代付下单</h1>
<p class="muted">测试商户：<?= order_escape($config['client_id']) ?> · 订单号自动生成</p>
<?php if ($error): ?><div class="error" role="alert"><?= order_escape($error) ?></div><?php endif; ?>
<?php if ($params): ?><div class="card result">
<h2><?= $type === 'collect' ? '代收' : '代付' ?>下单结果</h2>
<p>商户订单号：<?= order_escape($params['orderId']) ?></p>
<?php if ($result !== null): ?>
<p class="<?= (string)$result['code'] === '0' ? 'success' : '' ?>"><?= (string)$result['code'] === '0' ? '提交成功（最终状态请通过平台核实；填写回调地址后也可接收业务回调）' : '下单失败，请查看接口返回' ?></p>
<?php if ((string)$result['code'] === '0' && isset($result['payUrl']) && order_web_url($result['payUrl'])): ?>
<a class="link" href="<?= order_escape($result['payUrl']) ?>" target="_blank" rel="noopener noreferrer">打开支付页面</a>
<?php endif; ?>
<pre><?= order_escape(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
<?php endif; ?>
</div><?php endif; ?>
<div class="forms">
<?php foreach (array('collect' => '代收', 'payout' => '代付') as $formType => $title): ?>
<form method="post" action="index.php" class="card">
<h2><?= $title ?>下单</h2>
<input type="hidden" name="token" value="<?= order_escape($_SESSION['simple_order_token']) ?>">
<input type="hidden" name="type" value="<?= $formType ?>">
<label for="<?= $formType ?>_amount">金额（amount）</label>
<input id="<?= $formType ?>_amount" name="amount" type="number" min="0.01" max="999999999999.99" step="0.01" required value="<?= order_value('amount', $formType) ?>">
<?php if ($formType === 'payout'): ?>
<?php foreach (array('bankname' => '银行名称', 'accountName' => '账户姓名', 'accountNo' => '银行账号', 'cnic' => '身份证号', 'phone' => '手机号') as $field => $label): ?>
<label for="payout_<?= $field ?>"><?= $label ?>（<?= $field ?>）</label>
<input id="payout_<?= $field ?>" name="<?= $field ?>" type="text" maxlength="200" required value="<?= order_value($field, $formType) ?>">
<?php endforeach; endif; ?>
<label for="<?= $formType ?>_notifyUrl">回调地址（notifyUrl，可选）</label>
<input id="<?= $formType ?>_notifyUrl" name="notifyUrl" type="url" placeholder="https://example.com/notify（留空不传）" value="<?= order_value('notifyUrl', $formType) ?>">
<button type="submit">提交<?= $title ?>订单</button>
</form>
<?php endforeach; ?>
</div>
<p class="muted">请求异常时请保留商户订单号并核实状态，避免重复下单。</p>
</main>
<script>
document.querySelectorAll('form').forEach(function(form){form.addEventListener('submit',function(){document.querySelectorAll('button[type="submit"]').forEach(function(button){button.disabled=true;});form.querySelector('button').textContent='正在提交…';});});
</script>
</body></html>
