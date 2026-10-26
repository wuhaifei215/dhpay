# NuPaPay 印尼通道

上游协议为 [PNM 商户接入文档](https://www.showdoc.com.cn/PNM/11559060626060043)。控制器均独立实现，不依赖新增公共类。

| 功能 | 控制器代码 | 上游路径/类型 |
| --- | --- | --- |
| DANA 代收 | NuPaPayIdrDana | `/api/xd/collectionOrder`，`0403` |
| QRIS 代收 | NuPaPayIdrQris | `/api/xd/collectionOrder`，`0407` |
| 代收查单 | 上述两条代收控制器的 `queryOrder` | `/api/xd/queryDsOrder` |
| 银行代付 | NuPaPayIdrDF | `/api/xd/paymentOrder`，`transactionType=PAY` |
| 代付查单 | NuPaPayIdrDF 的 `PaymentQuery` | `/api/xd/queryDfOrder` |
| 余额查询 | NuPaPayIdrDF 的 `queryBalance/queryBalance2` | `/api/xd/balanceQuery` |

## 通道配置

商户号与签名密钥分别填写现有 `mch_id/signkey`。上游域名由 NuPaPay 提供，控制器不会猜测域名。

- 代收 `gateway`：上游域名或完整代收下单地址。
- 代付 `exec_gateway`：上游域名或完整代付下单地址。
- 代付 `query_gateway`：查单地址，可空，空时复用下单域名。
- 代付 `serverreturn`：余额地址，可空，空时复用下单域名。
- 代付 `APPID`：可选的固定联系电话（如 `6281234567890`）。
- 代付 `APPSECRET`：可选的固定联系邮箱。此通道不用这两个字段作为认证凭据。
- 按现有后台配置代收/代付通知 IP 白名单，公网回调域名使用现有站点配置。

在后台将相应控制器代码绑定到 IDR 产品及上游账号后即可路由；产品编号沿用现有配置，不在代码中分配。

## 下游参数

代收沿用 `/Pay_Create_payinIDR.html`，`pay_extends` 为 JSON 的 base64：

```json
{"real_name":"John Doe","bank_number":"081234567890","bank_name":"9006","phone":"6281234567890"}
```

`phone` 未传时从 `bank_number` 读取。支持 `08...`、`628...` 和 `+628...` 格式，发送给上游时统一为 `628...`。两条代收均读取 `bank_name`，按银行表映射后作为上游 `bankCode` 参与签名和请求，例如 `9006 → IDRBANK004`（BCA）、`9002 → IDRBANK001`（Mandiri）。也支持表内原始银行编码和完整银行名称。缺失或不支持的银行编号会直接报错，不默认传 `PAY`。

代付沿用 `/Payment_CreateDF_payoutIDR.html`，`type=Bank`。`bankname` 支持对外银行编号（如 BCA 的 `9006`）、上游原始编码（如 `IDRBANK004`）或银行表中的完整名称。控制器内收录 245 个上游银行编码及 144 个对外编号映射；未支持的银行/钱包类型会明确拒绝。

代付可通过现有 `extends` 传入 `base64_encode(JSON)`：

```json
{"phone":"6281234567890","email":"payer@example.com"}
```

扩展参数优先于上述固定通道配置。`CreateDF` 已将 base64 解码为 JSON 并保存在订单中，后台重提/查单不依赖原始 HTTP 请求。未提供有效电话或邮箱时不会提交上游，不生成虚构联系方式。

## 状态和签名

- 金额均为 IDR 原单位，两位小数，不乘除 100。
- 请求参数按 ASCII 排序，以 `key=value&...` 拼接后直接追加 MD5Key，再取大写 MD5。布尔值按 `true/false` 签名。
- 回调只对 `data` 的非空字段验签；查单只对 `result` 的非空字段验签，保留 `0`。
- 按本次业务要求，代收不做金额一致性校验。状态 `0/8` 按本地订单金额和现有手续费逻辑入账，上游 `amount/realPrice` 保留在日志中；失败状态 `1` 不入账。
- 代付状态 `0/1/2` 对应成功/失败/处理中；`3`（冲正）保留原状态并记录人工核账信息，避免对已结算订单重复退款。
- 代付只有明确失败 JSON 才返回失败。超时、HTTP 异常、非法 JSON 和不完整响应均保留处理中，查单确认后再处理。
- 回调成功入账或已完成幂等检查后返回纯文本 `success`；验签、订单校验、IP 或账务处理失败返回 `fail`。

## 本地验证

```powershell
php api/Tests/NuPaPayIntegrationTest.php
```

测试启动本地 HTTP 替身，覆盖实际 JSON 传输与签名、两条代收、银行映射、代付提交及未知结果、查单、余额、回调及重复通知，不连接真实支付上游。
