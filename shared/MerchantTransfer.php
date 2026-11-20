<?php

function transfer_merchant_balance($fromId, $toId, $amount, $currency, $parentId = null)
{
    if ($fromId <= 0 || $toId <= 0 || $fromId === $toId) {
        return ['status' => 0, 'msg' => '转出或目标商户不正确'];
    }
    $member = M('Member');
    $database = $member->db();
    $transactionStarted = false;
    try {
        $transactionStarted = $database->startTrans();
        if (!$transactionStarted) {
            return ['status' => 0, 'msg' => '转账失败'];
        }
        $where = ['currency' => $currency];
        if ($parentId !== null) {
            $where['parentid'] = $parentId;
        }

        // 使用相同的顺序锁定两条记录，防止相反方向的转账互相等待。
        $where['id'] = min($fromId, $toId);
        $first = $member->where($where)->lock(true)->find();
        $where['id'] = max($fromId, $toId);
        $second = $member->where($where)->lock(true)->find();
        $from = $fromId < $toId ? $first : $second;
        $to = $fromId < $toId ? $second : $first;
        if (!$from || !$to) {
            return ['status' => 0, 'msg' => '转出或目标商户不存在'];
        }
        if (bccomp($from['balance'], $amount, 4) < 0) {
            return ['status' => 0, 'msg' => '账上余额不足' . $amount . '，不能完成减金操作'];
        }
        $fromBalance = bcsub($from['balance'], $amount, 4);
        $toBalance = bcadd($to['balance'], $amount, 4);
        if (bccomp($toBalance, '99999999999.9999', 4) > 0) {
            return ['status' => 0, 'msg' => '目标商户余额超出允许范围'];
        }
        if (!$member->where(['id' => $fromId])->save(['balance' => $fromBalance])
            || !$member->where(['id' => $toId])->save(['balance' => $toBalance])) {
            return ['status' => 0, 'msg' => '转账失败'];
        }

        $now = time();
        $orderId = $fromId . 'TO' . $toId . date('YmdHis', $now);
        $ledger = [
            'money' => $amount,
            'datetime' => date('Y-m-d H:i:s', $now),
            'tongdao' => 0,
            'transid' => $orderId,
            'orderid' => $orderId,
            'lx' => 20,
            'currency' => $currency,
        ];
        if (!moneychangeadd($ledger + [
            'userid' => $fromId,
            'ymoney' => $from['balance'],
            'gmoney' => $fromBalance,
            'contentstr' => '商户内转，向商户(' . ($toId + 10000) . ')' . $to['username'] . '转出',
        ]) || !moneychangeadd($ledger + [
            'userid' => $toId,
            'ymoney' => $to['balance'],
            'gmoney' => $toBalance,
            'contentstr' => '商户内转，由商户(' . ($fromId + 10000) . ')' . $from['username'] . '转入',
        ]) || !$database->commit()) {
            return ['status' => 0, 'msg' => '转账失败'];
        }
        $transactionStarted = false;
        return ['status' => 1, 'from' => $from, 'to' => $to];
    } catch (\Throwable $error) {
        \Think\Log::write('商户内转失败: ' . $error->getMessage(), 'ERR');
        return ['status' => 0, 'msg' => '转账失败'];
    } finally {
        if ($transactionStarted) {
            try {
                $database->rollback();
            } catch (\Throwable $error) {
                \Think\Log::write('商户内转回滚失败: ' . $error->getMessage(), 'ERR');
            }
        }
    }
}
