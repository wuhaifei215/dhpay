<?php

function security_positive_amount($value)
{
    if (!is_string($value) || !preg_match('/\A[0-9]{1,11}(?:\.[0-9]{1,4})?\z/', $value)
        || bccomp($value, '0', 4) <= 0) {
        return null;
    }
    return $value;
}

function security_assert_route_name($value, $nested = false)
{
    $pattern = $nested ? '/\A[A-Za-z][A-Za-z0-9_]*(?:\/[A-Za-z][A-Za-z0-9_]*)*\z/'
        : '/\A[A-Za-z][A-Za-z0-9_]*\z/';
    if (!is_string($value) || !preg_match($pattern, $value)) {
        throw new InvalidArgumentException('请求路径无效');
    }
}

function security_assert_request_shape($value)
{
    if (!is_array($value)) {
        return;
    }
    $operator = isset($value[0]) && is_string($value[0]) ? strtolower(trim($value[0])) : '';
    if (in_array($operator, ['exp', 'bind'], true)
        || (in_array($operator, ['in', 'notin', 'not in'], true) && isset($value[2]) && $value[2] === 'exp')) {
        throw new InvalidArgumentException('Invalid request parameter');
    }
    foreach ($value as $key => $item) {
        if (is_string($key) && in_array(strtolower($key), ['_string', '_query', '_complex', '_logic'], true)) {
            throw new InvalidArgumentException('Invalid request parameter');
        }
        security_assert_request_shape($item);
    }
}

function security_validate_http_request()
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    try {
        security_assert_request_shape($_GET);
        security_assert_request_shape($_POST);
        security_assert_request_shape($_COOKIE);
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'PUT') {
            parse_str(file_get_contents('php://input'), $data);
            security_assert_request_shape($data);
        }
    } catch (InvalidArgumentException $error) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo '{"status":0,"msg":"请求参数错误"}';
        exit;
    }
}

function security_html($value)
{
    return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function security_json($value)
{
    $options = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $options |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    return json_encode($value, $options);
}

function security_js_string($value)
{
    return substr(security_json(is_scalar($value) ? (string) $value : ''), 1, -1);
}

function security_js_html($value)
{
    return security_js_string(security_html($value));
}

function security_html_url($value)
{
    $value = is_scalar($value) ? (string) $value : '';
    if (preg_match('/[\x00-\x20\x7f\\\\]/', $value)
        || !preg_match('~\A(?:https?://|/(?!/)|[A-Za-z0-9_.-]+/)~i', $value)) {
        return '';
    }
    return security_html($value);
}
