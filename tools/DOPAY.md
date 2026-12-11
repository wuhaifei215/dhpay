# DoPay 巴西 BRL/PIX 通道

通道代码：代收 `DoPay`、代付 `DoPayDF`。入口沿用 OwenPay 控制器结构，订单与余额金额按 DoPay 文档使用元，不乘 100。

## 文档与接口

DoPay 约定：[请求和响应](https://argjl004zu.apidog.io/2543225m0)、[RSA 签名](https://argjl004zu.apidog.io/2543226m0)。所有上游请求为 JSON POST，请求体原文做 RSA2048 SHA256 签名，Base64 放入 `Signature` 请求头。响应和回调均按收到的原始 body 验签。响应 `code` 为整数 `0` 表示接口成功。

DoPay 的部分查单页将响应 `Signature` 标为可选。这里的查单结果会影响入账和退款，因此客户端要求签名齐全；若实际网关不返回该头，查单会返回待核实状态，需与 DoPay 确认响应签名支持。

| 功能 | 上游路径 | 本地方法 | DoPay 文档 |
| --- | --- | --- | --- |
| 代收下单 | `/in/submit` | `DoPayController::Pay()` | [创建订单](https://argjl004zu.apidog.io/47782458e0) |
| 代收查单 | `/in/query` | `queryOrder()` | [查询订单](https://argjl004zu.apidog.io/47782469e0) |
| 代收回调 | 商户地址 | `/Pay_DoPay_notifyurl.html` | [回调](https://argjl004zu.apidog.io/47796719e0) |
| 代付下单 | `/out/submit` | `DoPayDFController::PaymentExec()` | [创建订单](https://argjl004zu.apidog.io/47796894e0) |
| 代付查单 | `/out/query` | `PaymentQuery()` | [查询订单](https://argjl004zu.apidog.io/47797264e0) |
| 代付回调 | 商户地址 | `/Payment_DoPayDF_notifyurl.html` | [回调](https://argjl004zu.apidog.io/47797291e0) |
| 余额 | `/amount/query` | `queryBalance()`、`queryBalance2()` | [余额查询](https://argjl004zu.apidog.io/47780807e0) |
| 代付凭证 | `/proof/query` | `PaymentProof()` | [查询凭证](https://argjl004zu.apidog.io/47780803e0) |

巴西网关基址为 DoPay 提供的 `https://brl.dopay888.com`。代收优先使用通道 `gateway`；字段为空时，`orderadd()` 采用控制器传入的该基址。下单始终使用 `orderadd()` 返回的 `$return['gateway']` 并追加接口路径；查单按同一规则选择地址。代付的 `exec_gateway` 需单独配置。文档域名不是交易网关。生产网关使用 HTTPS，保留证书校验。本地测试仅可使用 HTTP loopback 地址。

## 配置

| 参数 | 代收 DoPay | 代付 DoPayDF |
| --- | --- | --- |
| 商户号 | 子账号 `mch_id`，正整数 | 供应商 `mch_id`，正整数 |
| 平台公钥 | `DoPayController::$platformPublicKey` | `DoPayDFController::$platformPublicKey` |
| 商户私钥 | `DoPayController::$merchantPrivateKey` | `DoPayDFController::$merchantPrivateKey` |
| 下单地址 | 通道 `gateway`，为空时使用 DoPay 基址 | 供应商 `exec_gateway` |
| 查询地址 | 从 `gateway` 切换路径 | `query_gateway`，缺省复用下单网关 |
| 余额地址 | — | `serverreturn`，缺省复用下单网关 |

代收及三个站点的代付控制器已按 Newtecpay 控制器方式内置完整 PEM 格式的 DoPay 平台公钥和商户私钥。无需扩容数据库字段，也无需在供应商的 `public_key`、`private_key` 字段重复填写密钥。请求和回调均使用控制器内置密钥。更换密钥时需同步更新四份控制器。

代收默认异步地址由原系统生成，同步地址使用 `/Pay_DoPay_callbackurl.html`。代付回调域名沿用 `NOTIFY_DOMAIN`，并要求供应商 `notifyip` 配置 DoPay 回调来源 IP（多个 IP 用逗号分隔）。如需代收 CPF 实名校验，现有 `pay_attach` 可传 `{"name":"真实姓名","cpf":"11位CPF"}`，也可带 `extend`。`pay_attach` 不在现有下游 MD5 签名字段内，因此应只让可信的商户调用方传入；不生成虚构的实名信息。代付 `type` 接受 `CPF`、`PHONE`、`EMAIL`、`EVP`，对应上游 `PIX_CPF`、`PIX_PHONE`、`PIX_EMAIL`、`PIX_EVP`；真实 CPF 可随 `extends` JSON 传入。

代收下单在本地 `Data/YYYYMMDD/DoPay_HH.log` 记录提交报文、上游地址、返回数据及异常；代付三个站点的下单控制器沿用相同的本地日志机制，记录提交与返回。日志内容可能包含姓名、CPF 等订单资料，应按现有日志目录权限管理。

代收成功时 `H5_url` 指向本地 `PayPage/Index.html`，传入订单号、创建时间、金额和 PIX 文本；`QRcode` 返回同一 PIX 文本。PIX 优先取响应中的 `credential.pix`，兼容 `data.credential.pix` 和 `data.qrcode`。页面参数使用 URL 编码，避免 PIX 文本中的特殊字符被截断。

本仓库的巴西产品使用 `BRL` 币种标签及通用 `balance` 账本（见各站 `Application/Common/Conf/paytype.php`）；DoPay 网关金额按 BRL 元处理。

代收查询 `PAID` 返回 `1`，`CREATED/PAYING/FAILED` 返回 `false`，查询异常返回 `null`，查询本身不入账。代付查询 `CREATED/PAYING` 返回状态 `1`，`PAID` 返回 `2`，`FAILED/REFUND` 返回 `3`，查询异常或未知状态返回 `7`；已验签的失败结果若含上游原因，查询提示及回调写入的订单备注会拼接该原因。提交超时或响应验签失败时保留处理中，使用**原订单号**查单，避免重复出款。回调经原文验签及商户、订单、金额、上游单号和 IP 校验后才调用原有入账逻辑；仅成功落库后回复纯文本 `success`。余额统计使用 `available`，零余额有效。

正式环境需以真实商户配置进行供应商联调。
