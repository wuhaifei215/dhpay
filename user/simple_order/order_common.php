<?php

function simple_order_sign($params, $key)
{
    unset($params['sign']);
    ksort($params, SORT_STRING);
    $pairs = array();
    foreach ($params as $name => $value) {
        // 空值不参与签名；0 和 "0" 是有效参数值。
        if ($value === null || $value === '') {
            continue;
        }
        $pairs[] = $name . '=' . $value;
    }
    return strtoupper(md5(implode('&', $pairs) . '&key=' . $key));
}

function simple_order_params($type, $input, $config)
{
    if (!in_array($type, array('collect', 'payout'), true)) {
        throw new Exception('下单类型不正确。');
    }
    $fields = $type === 'collect' ? array('amount') : array('amount', 'bankname', 'accountName', 'accountNo', 'cnic', 'phone');
    $values = array();
    foreach ($fields as $field) {
        if (!isset($input[$field]) || !is_string($input[$field]) || trim($input[$field]) === '') {
            throw new Exception('请填写 ' . $field . '。');
        }
        $values[$field] = trim($input[$field]);
        if (strlen($values[$field]) > 200) {
            throw new Exception($field . ' 内容过长。');
        }
    }
    if (!preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,2})?$/D', $values['amount']) || !preg_match('/[1-9]/', $values['amount'])) {
        throw new Exception('金额必须大于 0，最多保留两位小数。');
    }
    if (isset($input['notifyUrl']) && !is_string($input['notifyUrl'])) {
        throw new Exception('回调地址格式不正确。');
    }
    $notifyUrl = isset($input['notifyUrl']) ? trim($input['notifyUrl']) : '';
    if ($notifyUrl !== '') {
        if (!filter_var($notifyUrl, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $notifyUrl)) {
            throw new Exception('回调地址必须是有效的 HTTP 或 HTTPS 地址。');
        }
        $values['notifyUrl'] = $notifyUrl;
    }
    $values['clientId'] = $config['client_id'];
    $values['orderId'] = ($type === 'collect' ? 'C' : 'P') . gmdate('YmdHis') . bin2hex(random_bytes(8));
    $values['sign'] = simple_order_sign($values, $config['key']);
    return $values;
}

function simple_order_send($url, $params)
{
    if (!function_exists('curl_init')) {
        throw new Exception('PHP 未启用 cURL 扩展。');
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($params, '', '&', PHP_QUERY_RFC3986),
        CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => false,
    ));
    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        throw new Exception('请求失败：' . $error . '。订单状态未知，请凭订单号核实后再操作。');
    }
    $data = json_decode($body, true);
    if ($status < 200 || $status >= 300 || !is_array($data) || !isset($data['code'])) {
        throw new Exception('接口返回异常（HTTP ' . $status . '）。订单状态未知，请凭订单号核实后再操作。');
    }
    return $data;
}
