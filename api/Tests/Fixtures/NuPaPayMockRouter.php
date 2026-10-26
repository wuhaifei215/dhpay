<?php

// 本地协议替身，仅使用虚构商户与账户，不访问真实NuPaPay。
header('Content-Type: application/json');
$data = json_decode(file_get_contents('php://input'), true);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
function fixtureSign(array $data)
{
    unset($data['sign']);
    ksort($data, SORT_STRING);
    $parts = [];
    foreach ($data as $name => $value) {
        if ($value === '' || $value === null) continue;
        $parts[] = $name . '=' . (is_bool($value) ? ($value ? 'true' : 'false') : $value);
    }
    return strtoupper(md5(implode('&', $parts) . 'fixture-key'));
}
function outputJson($data)
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
if (!is_array($data) || strpos(isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '', 'application/json') !== 0
    || empty($data['sign']) || $data['sign'] !== fixtureSign($data)) {
    outputJson(['success' => false, 'code' => 500, 'message' => 'mock: JSON/signature invalid']);
}
$merchant = isset($data['merchantNo']) ? $data['merchantNo'] : (isset($data['merchNo']) ? $data['merchNo'] : '');
if ($path === '/api/xd/collectionOrder') {
    $expectedBank = strpos($merchant, 'bank-check-') === 0 ? substr($merchant, strlen('bank-check-')) : 'IDRBANK004';
    if (!in_array($data['transactionType'], ['0403', '0407'], true) || $data['isCashier'] !== false
        || $data['bankCode'] !== $expectedBank || $data['orderAmount'] !== '10000.00' || $data['phone'] !== '6281234567890'
        || $data['payCardNo'] !== '081234567890' || $data['payName'] !== 'Fixture User'
        || strpos($data['notifyUrl'], 'Pay_NuPaPayIdr') === false) {
        outputJson(['success' => false, 'code' => 500, 'message' => 'mock: payin fields invalid']);
    }
    if ($merchant === 'qr-only') {
        outputJson(['success' => true, 'code' => 200, 'result' => ['qrCode' => '000201&test=QR/中文']]);
    }
    outputJson(['success' => true, 'code' => 200, 'result' => ['codeUrl' => 'https://cashier.example.test/' . $data['transactionType'], 'qrCode' => 'qr-fixture']]);
}
if ($path === '/api/xd/paymentOrder') {
    if ($data['transactionType'] !== 'PAY' || $data['bankCode'] !== 'IDRBANK004'
        || $data['orderAmount'] !== '10000.00' || $data['phone'] !== '6281234567890'
        || $data['email'] !== 'fixture@example.test' || $data['bankAccount'] !== '0012345678'
        || $data['payeeName'] !== 'Fixture User' || strpos($data['notifyUrl'], 'NuPaPayIdrDF_notifyurl.html') === false) {
        outputJson(['success' => false, 'code' => 500, 'message' => 'mock: payout fields invalid']);
    }
    if ($merchant === 'decline') outputJson(['success' => false, 'code' => 500, 'message' => 'validation rejected']);
    if ($merchant === 'invalid-json') { echo '<html>gateway error</html>'; exit; }
    if ($merchant === 'http504') { http_response_code(504); outputJson(['success' => false, 'code' => 500]); }
    if ($merchant === 'ambiguous') outputJson(['code' => 500, 'message' => 'uncertain']);
    outputJson(['success' => true, 'code' => 200, 'result' => ['orderNo' => 'DF-fixture', 'orderAmount' => '10000.00']]);
}
if ($path === '/api/xd/queryDsOrder' || $path === '/api/xd/queryDfOrder') {
    $result = ['orderNo' => $data['orderNo'], 'merchNo' => $merchant, 'amount' => '10000.00', 'orderState' => 0, 'refNo' => 'fixture-ref'];
    if (preg_match('/state([0-9]+)/', $merchant, $matches)) $result['orderState'] = (int)$matches[1];
    if ($path === '/api/xd/queryDsOrder') $result['realPrice'] = '8000.00';
    if ($merchant === 'amount-mismatch') $result['amount'] = '999.00';
    if ($merchant === 'wrong-order') $result['orderNo'] = 'another-order';
    if ($merchant === 'wrong-merchant') $result['merchNo'] = 'another-merchant';
    $result['sign'] = fixtureSign($result);
    if ($merchant === 'bad-sign') $result['sign'] = str_repeat('0', 32);
    outputJson(['code' => 200, 'result' => $result]);
}
if ($path === '/api/xd/balanceQuery') {
    outputJson(['code' => 200, 'result' => $merchant === 'zero' ? 0 : '1000.00']);
}
http_response_code(404);
outputJson(['code' => 404, 'message' => 'unknown mock endpoint']);
