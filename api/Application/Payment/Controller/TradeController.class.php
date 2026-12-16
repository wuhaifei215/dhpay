<?php
/**
 * Created by PhpStorm.
 * User: gaoxi
 * Date: 2017-10-30
 * Time: 21:24
 */
namespace Payment\Controller;

class TradeController extends CreateDFController
{
    public function __construct()
    {
        parent::__construct();
    }
    
    //代付查询
    public function query()
    {
        $currency= I('post.currency', '', 'string,strip_tags,htmlspecialchars');
        if (!$currency) {
            $this->showmessage('国家货币不能为空！');
        }
        $out_trade_no = I('request.out_trade_no', '', 'string,strip_tags,htmlspecialchars');
        if (!$out_trade_no) {
            $this->showmessage("缺少订单号");
        }
        $datetime = I('request.datetime', '', 'string,strip_tags,htmlspecialchars');
        if (!$datetime) {
            $this->showmessage("订单提交日期不能为空！");
        }
        $sign = I('request.pay_md5sign', '', 'string');
        if (!$sign) {
            $this->showmessage("缺少签名参数");
        }
        
        $memberid= I('post.mchid', 0, 'intval');
        if ($memberid == 0) {
            $this->showmessage('不存在的商户编号!');
        }else{
            $user_id = $memberid - 10000;
        }
        
        //用户信息
        $this->merchants = D('Member')->where(array('id' => $user_id,'currency'=>$currency))->find();
        if (empty($this->merchants)) {
            $this->showmessage('商户不存在！');
        }
        if (!$this->merchants['df_api']) {
            $this->showmessage('商户未开启此功能！');
        }
        if (isset($_SERVER['HTTP_X_FORWARDED_FOR']) && $_SERVER['HTTP_X_FORWARDED_FOR']) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        } elseif (isset($_SERVER['REMOTE_ADDR']) && $_SERVER['REMOTE_ADDR']) {
            $ip = $_SERVER['REMOTE_ADDR'];
        } else {
            $ip = get_client_ip();
        }
        $referer = getHttpReferer();
        if ($this->merchants['df_domain'] != '') {
            if (!checkDfDomain($referer, $this->merchants['df_domain'])) {
                $this->showmessage('请求来源域名与报备域名不一致！');
            }
        }
        if ($this->merchants['df_ip'] != '') {
            if (!checkDfIp($ip, $this->merchants['df_ip'])) {
                $this->showmessage('IP地址与报备IP不一致！当前请求IP：' . $ip);
            }
//            $hostname = getHost($referer);//请求来源域名
//            $domainIp = gethostbyname($hostname);//域名IP
//            if (!checkDfIp($domainIp, $this->merchants['df_ip'])) {
//                $this->showmessage('来源域名IP地址与报备IP不一致！');
//            }
        }
        $request = [
            'currency' =>$currency,
            'mchid' => $memberid,
            'out_trade_no' => $out_trade_no,
            'datetime' => $datetime
        ];

        $signature = $this->createSign($this->merchants['apikey'], $request);
        if ($signature != $sign) {
            ksort($_POST);
            $md5str = "";
            foreach ($_POST as $key => $val) {
                if (!empty($val) && $key != 'pay_md5sign') {
                    $md5str = $md5str . $key . "=" . $val . "&";
                }
            }
            // $sign = strtoupper(md5($md5str . "key=" . $this->merchants['apikey']));
            $result = [
                '提醒' => '请比对拼接顺序及签名',
                'POST数据' => $_POST,
                '拼接顺序' => substr($md5str, 0, strlen($md5str) - 1),
                // '签名' => $sign,
            ];
            $this->showmessage('签名验证失败', $result);
        }
        $where = [
            'currency' =>$currency,
            'userid' => $user_id,
            'out_trade_no' => $out_trade_no,
            'sqdatetime'=>['between',[date('Y-m-d H:i:s',strtotime($datetime . ' 00:00:00')),date('Y-m-d H:i:s',strtotime($datetime . ' 23:59:59'))]],
        ];
        $Wttklist = D('Wttklist');
        $order = $Wttklist->table($Wttklist->getRealTableName($datetime))->where($where)->find();
        if(!$order || empty($order)){
            $where = [
                'currency' =>$currency,
                'userid' => $user_id,
                'out_trade_no' => $out_trade_no,
                'sqdatetime'=>['between',[date('Y-m-d H:i:s',strtotime($datetime . ' 00:00:00')),date('Y-m-d H:i:s',strtotime($datetime . ' 23:59:59') + 86400)]],
            ];
            $t_date = date('Y-m-d',strtotime($datetime . ' 23:59:59') + 86400);
            $Wttklist = D('Wttklist');
            try {
                $order = $Wttklist->table($Wttklist->getRealTableName($t_date))->where($where)->find();
            } catch (\Exception $e) {
                
            }
        }
        // echo $Wttklist->table($Wttklist->getRealTableName($datetime))->getLastSql();
        // var_dump($order);
        if (!$order) {
            $return = [
                'status' => 'error',
                'msg' => '请求成功',
                'refCode' => '7',
                'refMsg' => '交易不存在',
            ];
        }else {
            if ($order['status'] == 0) {
                $refCode = '4';
                $refMsg = "待处理";
            } elseif ($order['status'] == 1) {
                $refCode = '3';
                $refMsg = "处理中";
            } elseif ($order['status'] == 2 || $order['status'] == 3) {
                $refCode = '1';
                $refMsg = "成功";
            } elseif ($order['status'] == 4 || $order['status'] == 5) {
                $refCode = '2';
                $refMsg = "失败";
            } elseif ($order['status'] == 6) {
                $refCode = '5';
                $refMsg = "驳回";
            } else {
                $refCode = '8';
                $refMsg = "未知状态";
            }
            $return = [
                'status' => 'success',
                'msg' => '请求成功',
                'orderType' => 'df',
                'mchid' => $memberid,
                'out_trade_no' => $order['out_trade_no'],
                'amount' => $order['money'],
                'transaction_id' => $order['orderid'],
                'refCode' => $refCode,
                'refMsg' => $refMsg,
            ];
            if ($refCode == 1) {
                $return['success_time'] = $order['cldatetime'];
            }
            $return['sign'] = $this->createSign($this->merchants['apikey'], $return);
        }
        echo json_encode($return);
        exit;
    }

    //余额查询
    public function balance()
    {
        $currency= I('post.currency', '', 'string,strip_tags,htmlspecialchars');
        if (!$currency) {
            $this->showmessage('国家货币不能为空！');
        }
        $sign = I('request.pay_md5sign', '', 'string');
        if (!$sign) {
            $this->showmessage("签名参数不能为空！");
        }

        $memberid= I('post.mchid', 0, 'intval');
        if ($memberid == 0) {
            $this->showmessage('不存在的商户编号!');
        }else{
            $user_id = $memberid - 10000;
        }
        
        //用户信息
        $this->merchants = D('Member')->where(array('id' => $user_id,'currency'=>$currency))->find();
        if (empty($this->merchants)) {
            $this->showmessage('商户不存在！');
        }
        if (!$this->merchants['df_api']) {
            $this->showmessage('商户未开启此功能！');
        }
        if (isset($_SERVER['HTTP_X_FORWARDED_FOR']) && $_SERVER['HTTP_X_FORWARDED_FOR']) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        } elseif (isset($_SERVER['REMOTE_ADDR']) && $_SERVER['REMOTE_ADDR']) {
            $ip = $_SERVER['REMOTE_ADDR'];
        } else {
            $ip = get_client_ip();
        }
        $referer = getHttpReferer();
        if ($this->merchants['df_domain'] != '') {
            if (!checkDfDomain($referer, $this->merchants['df_domain'])) {
                $this->showmessage('请求来源域名与报备域名不一致！');
            }
        }
        if ($this->merchants['df_ip'] != '') {
            if (!checkDfIp($ip, $this->merchants['df_ip'])) {
                $this->showmessage('IP地址与报备IP不一致！当前请求IP：' . $ip);
            }
//            $hostname = getHost($referer);//请求来源域名
//            $domainIp = gethostbyname($hostname);//域名IP
//            if (!checkDfIp($domainIp, $this->merchants['df_ip'])) {
//                $this->showmessage('来源域名IP地址与报备IP不一致！');
//            }
        }

        $request = [
            'mchid' => $memberid,
            'currency'=>$currency
        ];

        $signature = $this->createSign($this->merchants['apikey'], $request);
        if ($signature != $sign) {
            ksort($_POST);
            $md5str = "";
            foreach ($_POST as $key => $val) {
                if (!empty($val) && $key != 'pay_md5sign') {
                    $md5str = $md5str . $key . "=" . $val . "&";
                }
            }
            // $sign = strtoupper(md5($md5str . "key=" . $this->merchants['apikey']));
            $result = [
                '提醒' => '请比对拼接顺序及签名',
                'POST数据' => $_POST,
                '拼接顺序' => substr($md5str, 0, strlen($md5str) - 1),
                // '签名' => $sign,
            ];
            $this->showmessage('签名验证失败', $result);
        }
        $return = [
            'status' => 'success',
            'msg' => '请求成功',
            'mchid' => $memberid,
        ];
        $return['sign'] = $this->createSign($this->merchants['apikey'], $return);
        $return['data'] = [
            'currency' => $this->merchants['currency'],
            'balance' => $this->merchants['balance'],//菲律宾可提现余额
            'blockedbalance' => $this->merchants['blockedbalance'],//菲律宾冻结余额
        ];
        echo json_encode($return);
    }
    
    //获取凭证
    public function voucher(){
        $currency= I('post.currency', '', 'string,strip_tags,htmlspecialchars');
        if (!$currency) {
            $this->showmessage('国家货币不能为空！');
        }
        $out_trade_no = I('request.out_trade_no', '', 'string,strip_tags,htmlspecialchars');
        if (!$out_trade_no) {
            $this->showmessage("缺少订单号");
        }
        $datetime = I('request.datetime', '', 'string,strip_tags,htmlspecialchars');
        if (!$datetime) {
            $this->showmessage("订单提交日期不能为空！");
        }
        $sign = I('request.pay_md5sign', '', 'string');
        if (!$sign) {
            $this->showmessage("缺少签名参数");
        }

        $memberid= I('post.mchid', 0, 'intval');
        if ($memberid == 0) {
            $this->showmessage('不存在的商户编号!');
        }else{
            $user_id = $memberid - 10000;
        }
        
        //用户信息
        $this->merchants = D('Member')->where(array('id' => $user_id))->find();
        if (empty($this->merchants)) {
            $this->showmessage('商户不存在！');
        }
        if (!$this->merchants['df_api']) {
            $this->showmessage('商户未开启此功能！');
        }
        if (isset($_SERVER['HTTP_X_FORWARDED_FOR']) && $_SERVER['HTTP_X_FORWARDED_FOR']) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        } elseif (isset($_SERVER['REMOTE_ADDR']) && $_SERVER['REMOTE_ADDR']) {
            $ip = $_SERVER['REMOTE_ADDR'];
        } else {
            $ip = get_client_ip();
        }
        $referer = getHttpReferer();
        if ($this->merchants['df_domain'] != '') {
            if (!checkDfDomain($referer, $this->merchants['df_domain'])) {
                $this->showmessage('请求来源域名与报备域名不一致！');
            }
        }
        if ($this->merchants['df_ip'] != '') {
            if (!checkDfIp($ip, $this->merchants['df_ip'])) {
                $this->showmessage('IP地址与报备IP不一致！当前请求IP：' . $ip);
            }
//            $hostname = getHost($referer);//请求来源域名
//            $domainIp = gethostbyname($hostname);//域名IP
//            if (!checkDfIp($domainIp, $this->merchants['df_ip'])) {
//                $this->showmessage('来源域名IP地址与报备IP不一致！');
//            }
        }
        $request = [
            'currency'=>$currency,
            'mchid' => $memberid,
            'out_trade_no' => $out_trade_no,
            'datetime' => $datetime
        ];

        $signature = $this->createSign($this->merchants['apikey'], $request);
        if ($signature != $sign) {
            ksort($_POST);
            $md5str = "";
            foreach ($_POST as $key => $val) {
                if (!empty($val) && $key != 'pay_md5sign') {
                    $md5str = $md5str . $key . "=" . $val . "&";
                }
            }
            // $sign = strtoupper(md5($md5str . "key=" . $this->merchants['apikey']));
            $result = [
                '提醒' => '请比对拼接顺序及签名',
                'POST数据' => $_POST,
                '拼接顺序' => substr($md5str, 0, strlen($md5str) - 1),
                // '签名' => $sign,
            ];
            $this->showmessage('签名验证失败', $result);
        }
        $where = [
            'currency'=>$currency,
            'userid' => $user_id,
            'out_trade_no' => $out_trade_no,
            'sqdatetime'=>['between',[date('Y-m-d H:i:s',strtotime($datetime . ' 00:00:00')),date('Y-m-d H:i:s',strtotime($datetime . ' 23:59:59'))]],
        ];
        $Wttklist = D('Wttklist');
        $order = $Wttklist->table($Wttklist->getRealTableName($datetime))->where($where)->find();
        if(!$order || empty($order)){
            $where = [
                'currency'=>$currency,
                'userid' => $user_id,
                'out_trade_no' => $out_trade_no,
                'sqdatetime'=>['between',[date('Y-m-d H:i:s',strtotime($datetime . ' 00:00:00')),date('Y-m-d H:i:s',strtotime($datetime . ' 23:59:59') + 86400)]],
            ];
            $t_date = date('Y-m-d',strtotime($datetime . ' 23:59:59') + 86400);
            $Wttklist = D('Wttklist');
            try {
                $order = $Wttklist->table($Wttklist->getRealTableName($t_date))->where($where)->find();
            } catch (\Exception $e) {
                
            }
        }
        if (!$order) {
            $return = [
                'status' => 'error',
                'msg' => '请求成功',
                'refCode' => '7',
                'refMsg' => '交易不存在',
            ];
        }else {
            if ($order['status'] == 2 || $order['status'] == 3) {
                $return = [
                    'status' => 'success',
                    'msg' => '请求成功',
                    'mchid' => $memberid,
                    'out_trade_no' => $order['out_trade_no'],
                    'transaction_id' => $order['orderid'],
                    'refCode' => '1',
                    'refMsg' => '代付成功',
                    'voucherUrl' => 'https://' . C('DOMAIN') . '/Payment_Index_voucher.html?casOrdNo=' . $order['orderid'] . '&currency=' . $currency,
                ];
            }else{
                $return = [
                    'status' => 'error',
                    'msg' => '请求成功',
                    'refCode' => '8',
                    'refMsg' => '交易订单状态异常，请查询订单',
                ];
            }
            $return['sign'] = $this->createSign($this->merchants['apikey'], $return);
        }
        echo json_encode($return);
        exit;
    }

}