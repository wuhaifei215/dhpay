<?php
namespace Admin\Controller;
use Think\Controller;
use Think\Page;

class JavaHTController extends BaseController
{
    protected $remote;

    public function __construct()
    {
        parent::__construct();
        $this->remote = M('', null, 'mysql://tatech:66paysql@150.109.127.17:3306/pay#utf8');
    }

    //列表
    public function index()
    {
        // date_default_timezone_set('PRC');               //设置北京时间为默认时区
        $day_time = strtotime(date("Y-m-d"), time());    //当天零时时间戳

        $redis = new \Redis();        //创建一个redis对象
        $redis->connect('150.109.127.17', '6379');        //连接 Redis 服务
        $redis->auth('cooljava!@#89.');        //密码验证

        $where = [];
        $size = 15;
        $rows = I('get.rows', $size, 'intval');
        if ($rows <= 0) {
            $rows = $size;
        }
        $page = max(1, I('get.p/d', 1));
        $id = I('get.id/d', 0);
        if ($id > 0) {
            $where['id'] = $id;
        }
        $channel_account = M('channel_account')->field('mch_id,title')->where(['channel_id' => '213'])->select();
        $account = [];
        foreach ($channel_account as $cv) {
            $account[$cv['mch_id']] = $cv['title'];
        }
        $count = $this->remote->table('payUser')->where($where)->count('id');
        $list = $this->remote->table('payUser')->where($where)->order('id desc')->page($page, $rows)->select();
        foreach ($list as $lk => $lv) {
            if (!empty($account[$lv['userid']])) {
                $list[$lk]['online'] = $redis->get('auth_token_' . $lv['authtoken']);
                $list[$lk]['title'] = $account[$lv['userid']];
                //计算完成总额
                $sum = M('order')->where(['pay_channel_account' => $account[$lv['userid']], ['pay_status' => ['between', [1, 2]]]])->sum('pay_amount');
                if ($sum == 'null' || $sum == '') {
                    $sum = 0;
                }
                $list[$lk]['all_amount'] = sprintf('%.2f', $sum);

                //计算当日完成金额
                $day_amount = M('order')->where([
                    'pay_channel_account' => $account[$lv['userid']],
                    'pay_successdate' => ['gt', $day_time],
                    'pay_status' => ['neq', 0]
                ])->sum('pay_amount');
                if ($day_amount == 'null' || $day_amount == '') {
                    $day_amount = 0;
                }
                $list[$lk]['day_amount'] = sprintf('%.2f', $day_amount);
            }
        }
        $page = new Page($count, $rows);
        $this->assign('count', $count);
        $this->assign("list", $list);
        //取消令牌
        C('TOKEN_ON', false);
        $this->assign('page', $page->show());
        $this->display();
    }

    public function addclient()
    {
        if (IS_POST) {
            //防止跨站请求伪造
            if (parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_HOST) !== C('DOMAIN')) {
                $this->ajaxReturn(['status' => 0, 'msg' => 'Denied']);
            }
            $data = $this->clientFields();
            if ($this->remote->table('payUser')->where('userid = :userid')->bind(':userid', $data['userid'])->getField('id')) {
                $this->ajaxReturn(['status' => 0, 'msg' => '客户端已存在！']);
            }
            if ($this->remote->table('payUser')->where('authtoken = :authtoken')->bind(':authtoken', $data['authtoken'])->getField('id')) {
                $this->ajaxReturn(['status' => 0, 'msg' => '授权码已存在！']);
            }
            $driver = $this->remote->db();
            if (!$driver->startTrans()) {
                $this->ajaxReturn(['status' => 0, 'msg' => '添加客户端失败']);
            }
            try {
                if (!$this->remote->table('payUser')->add($data)
                    || !$this->remote->table('merchantUser')->add(['userid' => $data['userid'], 'effectivenesstype' => 1])
                    || !$driver->commit()) {
                    throw new \RuntimeException('Unable to add client');
                }
            } catch (\Throwable $error) {
                $driver->rollback();
                $this->ajaxReturn(['status' => 0, 'msg' => '添加客户端失败']);
                return;
            }

            $this->ajaxReturn(['status' => true]);
        }
        $this->display();
    }

    public function editclient()
    {
        if (IS_POST) {
            if (parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_HOST) !== C('DOMAIN')) {
                $this->ajaxReturn(['status' => 0, 'msg' => 'Denied']);
            }
            $id = $this->clientId();
            $change_result = $this->remote->table('payUser')->where(['id' => $id])->save($this->clientFields());
            $this->ajaxReturn(['status' => $change_result]);

        } else {
            $id = $this->clientId();
            $admin_info = $this->remote->table('payUser')->where(['id' => $id])->find();
            $this->assign('admin_info', $admin_info);
            $this->display();
        }
    }

    public function deleteclient()
    {
        if (parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_HOST) !== C('DOMAIN')) {
            $this->ajaxReturn(['status' => 0, 'msg' => 'Denied']);
        }
        $id = $this->clientId();
        $driver = $this->remote->db();
        if (!$driver->startTrans()) {
            $this->ajaxReturn(['status' => 0, 'msg' => '删除客户端失败']);
        }
        try {
            $client = $this->remote->table('payUser')->field('id,userid')->where(['id' => $id])->lock(true)->find();
            if (empty($client)) {
                $driver->rollback();
                $message = '客户端不存在!';
            } else {
                $result = $this->remote->table('payUser')->where(['id' => $id])->delete();
                if (!$result || false === $this->remote->table('merchantUser')->where('userid = :userid')->bind(':userid', $client['userid'])->delete()
                    || !$driver->commit()) {
                    throw new \RuntimeException('Unable to delete client');
                }
            }
        } catch (\Throwable $error) {
            $driver->rollback();
            $message = '删除客户端失败';
        }
        if (isset($message)) {
            $this->ajaxReturn(['status' => 0, 'msg' => $message]);
            return;
        }
        $this->ajaxReturn(['status' => $result]);
    }

    private function clientId()
    {
        $id = I('id', null, false);
        if (!is_string($id) || !ctype_digit($id) || (int) $id <= 0) {
            $this->ajaxReturn(['status' => 0, 'msg' => '客户端ID格式错误']);
        }
        return (int) $id;
    }

    private function clientFields()
    {
        $required = [
            'userid' => '请输入客户端Id!',
            'authtoken' => '请输入授权码!',
            'expiredate' => '请输入授权码过期时间',
        ];
        $data = [];
        foreach ($required as $field => $message) {
            $value = I('post.' . $field, '', false);
            if (!is_string($value) || $value === '') {
                $this->ajaxReturn(['status' => 0, 'msg' => $message]);
            }
            $data[$field] = $value;
        }
        $notifyAddress = I('post.notifyaddress', '', false);
        if (!is_string($notifyAddress)) {
            $this->ajaxReturn(['status' => 0, 'msg' => '通知地址格式错误']);
        }
        $data['notifyaddress'] = $notifyAddress;
        return $data;
    }

}

?>
