<?php
namespace Common\Service;

use InvalidArgumentException;

/** 测试商户后台下单，沿用本项目商户 API 的字段及签名规则。 */
final class TestOrder
{
    const MEMBER = '10002';

    // 菜单、表单和提交使用同一规则。改名后旧会话不能继续下单。
    public static function canAccess()
    {
        if (!defined('IS_ROOT') || !IS_ROOT || !defined('UID') || !UID) {
            return false;
        }
        $admin = session('admin_auth');
        $name = $admin['username'] ?? '';
        if (($admin['uid'] ?? null) !== UID || !in_array($name, ['hxwx', 'xiaomi'], true)) {
            return false;
        }
        return M('Admin')->where(['id' => UID])->getField('username') === $name;
    }

    // 币种、接口后缀、产品名称。请求不能指定商户、接口地址或密钥。
    private const PRODUCTS = [
        7710 => ['BRL', 'BRL', '巴西H5'],
        7711 => ['BRL', 'BRL', '巴西QR'],
        7712 => ['BRL', 'BRL', '巴西H5--CPF'],
        7713 => ['PKR', 'PAK', '巴基斯坦PK'],
        7719 => ['PKR', 'PAK', 'jazzcash'],
        7720 => ['PKR', 'PAK', 'easypaisa'],
        7721 => ['PKR', 'PAK', 'jazzcash-直连'],
        7722 => ['PKR', 'PAK', 'easypaisa-直连'],
        7714 => ['PHP', 'PHP', 'Gcash伪原生'],
        7715 => ['PHP', 'PHP', 'Gcash(QRPH)'],
        7716 => ['PHP', 'PHP', 'Maya'],
        7717 => ['PHP', 'PHP', 'Gcash原生'],
        7723 => ['VND', 'VN', '越南-zalo-扫码'],
        7724 => ['VND', 'VN', '越南-momo-扫码'],
        7725 => ['VND', 'VN', '越南-viettelpay-扫码'],
        7726 => ['VND', 'VN', '越南-银行卡'],
        7727 => ['VND', 'VN', '越南-银行卡直连'],
        7728 => ['VND', 'VN', '越南-银行卡-扫码'],
        7729 => ['VND', 'VN', '越南-点卡'],
        7730 => ['IDR', 'IDR', '印尼Qris'],
        7731 => ['IDR', 'IDR', '印尼Dana'],
        7732 => ['INR', 'IND', '印度'],
        7733 => ['INR', 'IND', '印度'],
        7734 => ['INR', 'IND', '印度'],
        7738 => ['INR', 'IND', '印度UPI'],
        7739 => ['INR', 'IND', '印度原生'],
        7740 => ['INR', 'IND', '印度唤醒'],
        7735 => ['BDT', 'BD', '孟加拉-BKash'],
        7736 => ['BDT', 'BD', '孟加拉-Nagad'],
        7737 => ['BDT', 'BD', '孟加拉-Rocket'],
    ];

    public static function channels($payout)
    {
        return self::PRODUCTS;
    }

    private static function domain($name)
    {
        $host = trim((string) C($name));
        if (!$host || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new InvalidArgumentException('请检查站点域名配置 ' . $name);
        }
        return 'https://' . $host;
    }

    public static function notifyUrl()
    {
        return self::domain('DOMAIN') . '/Home_TestReceipt_notify.html';
    }

    private static function key()
    {
        $key = M('Member')->where(['id' => (int) self::MEMBER - 10000])->getField('apikey');
        if (!is_string($key) || trim($key) === '') {
            throw new InvalidArgumentException('请检查测试商户及其 API 密钥配置。');
        }
        return $key;
    }

    private static function field(array $input, $name, $limit = 128)
    {
        $value = $input[$name] ?? '';
        if (!is_string($value) || strlen($value) > $limit || !preg_match('//u', $value)
            || preg_match('/[\x00-\x1f\x7f<>&]/', $value)) {
            throw new InvalidArgumentException('字段格式不正确，请检查 ' . $name);
        }
        return trim($value);
    }

    public static function prepare(array $input, $payout)
    {
        $code = self::field($input, 'bankcode', 8);
        $channels = self::channels($payout);
        if (!isset($channels[$code])) {
            throw new InvalidArgumentException('请选择可用通道。');
        }
        [$currency, $route] = $channels[$code];
        $amount = self::field($input, 'amount', 16);
        if (!preg_match('/\A(?:0|[1-9]\d{0,10})(?:\.\d{1,2})?\z/', $amount) || (float) $amount <= 0) {
            throw new InvalidArgumentException('金额必须大于零，最多保留两位小数。');
        }
        $suffix = date('YmdHis') . random_int(100000, 999999);
        if ($payout) {
            $order = $suffix;
            $fields = self::payout($input, $code, $currency, $amount, $order);
            $path = '/Payment_CreateDF_payout';
        } else {
            $order = 'E' . $suffix;
            $fields = self::payin($input, $code, $currency, $amount, $order);
            $path = '/Pay_Create_payin';
        }
        return [
            'url' => self::domain('API_DOMAIN') . $path . $route . '.html',
            'order' => $order,
            'fields' => $fields,
        ];
    }

    private static function payin(array $input, $code, $currency, $amount, $order)
    {
        $fields = [
            'pay_memberid' => self::MEMBER,
            'pay_orderid' => $order,
            'pay_amount' => $amount,
            'pay_applydate' => date('Y-m-d H:i:s'),
            'pay_bankcode' => $code,
            'pay_notifyurl' => self::notifyUrl(),
            'pay_callbackurl' => self::domain('DOMAIN') . '/Home_TestReceipt_result.html',
            'pay_currency' => $currency,
        ];
        if ($currency === 'PKR') {
            foreach (['cnic', 'phone'] as $name) {
                $extra[$name] = self::field($input, $name);
                if ($extra[$name] === '') {
                    throw new InvalidArgumentException('请填写通道所需的扩展字段 ' . $name);
                }
            }
        }
        if ($currency === 'IDR') {
            foreach (['real_name', 'bank_number', 'bank_name'] as $name) {
                $extra[$name] = self::field($input, $name);
                if ($extra[$name] === '') {
                    throw new InvalidArgumentException('请填写通道所需的扩展字段 ' . $name);
                }
            }
        }
        $fields['pay_md5sign'] = createSign(self::key(), $fields);
        if (isset($extra)) {
            $fields['pay_extends'] = base64_encode(json_encode($extra));
        }
        $fields['pay_attach'] = '1234|456';
        $fields['pay_productname'] = 'Vip基础服务';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            $fields['ip'] = $ip;
        }
        return $fields;
    }

    private static function payout(array $input, $code, $currency, $amount, $order)
    {
        $fields = [
            'mchid' => self::MEMBER,
            'out_trade_no' => $order,
            'money' => $amount,
            'bankcode' => $code,
            'currency' => $currency,
            'notifyurl' => self::notifyUrl(),
        ];
        foreach (['accountname', 'cardnumber', 'type', 'bankname', 'subbranch'] as $name) {
            $fields[$name] = self::field($input, $name);
        }
        if ($fields['accountname'] === '' || $fields['cardnumber'] === '') {
            throw new InvalidArgumentException('请填写收款人和收款账号。');
        }
        if (in_array($currency, ['PKR', 'INR', 'BDT'], true) && !$fields['bankname']) {
            throw new InvalidArgumentException('请填写银行名称或编码。');
        }
        if (in_array($currency, ['IDR', 'INR', 'BDT'], true) && !$fields['subbranch']) {
            throw new InvalidArgumentException('请填写支行或 IFSC。');
        }
        $extra = $input['extends'] ?? '';
        if (!is_string($extra) || strlen($extra) > 2048 || !preg_match('//u', $extra)) {
            throw new InvalidArgumentException('扩展参数格式不正确。');
        }
        $extra = trim($extra);
        if ($currency === 'PKR' && $extra !== '') {
            if (!is_object(json_decode($extra))) {
                throw new InvalidArgumentException('巴基斯坦通道的扩展参数须为 JSON 对象。');
            }
            $extra = base64_encode($extra);
        }
        // 直接传递的扩展参数不能混入签名分隔符或表单换行。
        if (preg_match('/[\x00-\x1f\x7f&<>]/', $extra)) {
            throw new InvalidArgumentException('扩展参数包含不支持的字符。');
        }
        $fields['extends'] = $extra;
        $fields['pay_md5sign'] = createSign(self::key(), $fields);
        return $fields;
    }

    // 只核验测试商户的回执，不更新订单和资金状态。
    public static function validReceipt(array $data)
    {
        $fields = [];
        foreach (['memberid', 'orderid', 'transaction_id', 'amount', 'datetime', 'returncode', 'msg'] as $name) {
            $value = $data[$name] ?? '';
            if (!is_string($value) || ($name !== 'msg' && $value === '')) {
                return false;
            }
            $fields[$name] = $value;
        }
        $sign = $data['sign'] ?? '';
        if ($fields['memberid'] !== self::MEMBER || !is_string($sign) || !preg_match('/^[0-9A-F]{32}$/D', $sign)) {
            return false;
        }
        try {
            return hash_equals(createSign(self::key(), $fields), $sign);
        } catch (InvalidArgumentException $e) {
            return false;
        }
    }
}
