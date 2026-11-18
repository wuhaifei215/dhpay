-- 已执行产品策略迁移的数据库使用此脚本，允许同一商户、产品分别配置代收和代付策略。
ALTER TABLE `pay_member_strategy`
  DROP INDEX `uk_userid_productid`,
  ADD UNIQUE KEY `uk_userid_productid_type` (`userid`, `productid`, `type`);
