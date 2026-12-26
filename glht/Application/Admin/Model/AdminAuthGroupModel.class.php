<?php
namespace Admin\Model;

class AdminAuthGroupModel extends BaseModel
{
    protected $tableName = 'auth_group';
    
    /**
     * 获取角色列表
     * @params $type=1有分页，2无分布全部数据
     */
    public function getGroupList($user_id = 0)
    {
        $where = array(
            'status' => parent::NORMAL_STATUS,
        );
        
        $count = $this->where($where)->count();
        
        $page = new \Think\Page($count, parent::PAGE_LIMIT);
        if(!$user_id){
            $list = $this->where($where)->limit($page->firstRow, $page->listRows)->order('id asc')->select();
        }else{
            $where = array(
                'a.status' => 1,
            );
            $field = "a.*,b.uid";
            $join = "LEFT JOIN admin_auth_group_access b ON a.id=b.group_id AND b.uid={$user_id}";
            $list = $this->alias('a')->field($field)->join($join)->where($where)->order('a.is_manage DESC,a.id DESC')->select();
        }
        
        
        return array(
            'list' => $list,
            'page' => $page->show(),
        );
    }
    
    /**
     * 根据id查找角色信息
     * @param unknown $id
     */
    public function findGroup($id)
    {
        $where = array(
            'id'     => $id,
            'status' => parent::NORMAL_STATUS,
        );
        return $this->where($where)->find();
    }
    
    /**
     * 根据id修改状态
     * @param unknown $id
     */
    public function changeResult($id, $status)
    {
        $where = array(
            'id' => $id,
        );
        return $this->where($where)->setField('status', $status);
    }

    // 只更新当前页面读取的版本，保存后核对完整权限串，避免数据库静默截断。
    public function addAuthRule($rules, $roleId, $previous)
    {
        $where = ['id' => $roleId, 'status' => parent::NORMAL_STATUS];
        $this->startTrans();
        try {
            $updated = $this->where($where + ['rules' => $previous])->save(['rules' => $rules]);
            if ($updated === false || ($updated === 0 && $rules !== $previous)
                || $this->where($where)->lock(true)->getField('rules') !== $rules) {
                $this->rollback();
                return false;
            }
            return $this->commit();
        } catch (\Throwable $e) {
            $this->rollback();
            return false;
        }
    }
}
