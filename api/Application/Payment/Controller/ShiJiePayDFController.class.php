<?php

namespace Payment\Controller;

class ShiJiePayDFController extends PaymentController
{
    private const CREATE_PATH = '/api/PH/payout/create';
    private const QUERY_PATH = '/api/PH/payout/Query/bill';
    private const BALANCE_PATH = '/api/info/Query/balance';

    private $code = '';
    private $bankCodeArr = [
        'allbank' => 'GW_ALB',          // AllBank (A Thrift Bank), Inc.
        'bangkomabuhay' => 'GW_BMB',    // Bangko Mabuhay
        'bankofchina' => 'GW_BCH',      // Bank of China
        'bankofcommerce' => 'GW_BOC',    // Bank of Commerce
        'bpibanko' => 'GW_BGB',         // BanKo, A subsidiary of BPI
        'bdo' => 'GW_ONB',              // BDO Network Bank
        'binangonan' => 'BIU',          // Binangonan Rural Bank (BRBDigital)
        'camalig' => 'GW_CMG',          // Camalig Bank
        'cantilan' => 'GW_CBI',         // Cantilan Bank
        'sme' => 'GW_SME',              // CARD SME Bank
        'cebuanal' => 'GW_CLB',         // Cebuana Lhuillier Bank/ Cebuana Xpress
        'chinabanksavings' => 'cbs',    // China Bank Savings
        'cisbayad' => 'GW_CIS',         // CIS Bayad Center/ Bayad
        'dbp' => 'GW_DBP',              // Development Bank of the Philippines
        'gotyme' => 'GW_GOT',           // GoTyme Bank
        'grabpay' => 'GW_GBY',          // GrabPay
        'iremit' => 'GW_IRI',           // I-Remit/iCASH
        'infoserve' => 'GW_IEM',        // Infoserve / Nationlink
        'legazpi' => 'GW_LSB',          // Legazpi Savings Bank
        'metrobank' => 'mb',            // Metrobank
        'mcb' => 'GW_MCB',              // Mindanao Consolidated CoopBank
        'netbank' => 'GW_NBK',          // NetBank
        'omnipay' => 'GW_OPI',          // Omnipay, Inc.
        'ownb' => 'OWNB',               // Own Bank
        'palawanpay' => 'GW_PPS',       // PalawanPay
        'partnerrb' => 'GW_PAR',        // Partner Rural Bank (Cotabato), Inc.
        'pdax' => 'GW_PDX',             // PDAX
        'queenbank' => 'GW_QCB',        // Queenbank
        'quezonbank' => 'GW_QRB',       // Quezon Capital Rural Bank
        'rcbc' => 'GW_RCI',             // RCBC / Diskartech
        'seabank' => 'GW_SEA',          // Seabank
        'shopeepay' => 'GW_SPP',        // ShopeePay
        'standard_chartered' => 'GW_SCB', // Standard Chartered Bank
        'starpay' => 'GW_SPY',          // Starpay
        'tayocash' => 'GW_TCI',         // TayoCash
        'tonik' => 'GW_TDB',            // Tonik Bank
        'traxionpay' => 'GW_TPI',      // TraxionPay/ DigiCOOP/ COOPNET
        'ucpb' => 'GW_USB',             // UCPB Savings Bank
        'unionbank' => 'GW_UBP',        // Union Bank of the Philippines
        'uniondigital' => 'GW_UDB',     // UnionDigital Bank
        'uno' => 'GW_UNO',              // UNOBank
        'mayabank' => 'GW_MYA',         // Maya Bank
        'philtrust' => 'GW_PTC',        // PhilTrust Bank
        'psbank' => 'GW_PSB',           // PSBank
        'veterans' => 'GW_PVB',         // Philippine Veterans Bank
        'pnb' => 'GW_PNB',              // PNB
        'cimb' => 'GW_CPI',             // CIMB Bank Philippines
        'chinabank' => 'GW_CBC',        // China Bank
        'eastwest' => 'GW_EWB',         // EastWest Bank
        'eastwest_rural' => 'GW_EWR',   // Komo/ EastWest Rural Bank
        'security' => 'GW_SEC',         // Security Bank
        'sterling' => 'GW_SBA',         // Sterling Bank of Asia
        'robinsons' => 'GW_RBN',        // Robinsons Bank
        'pbcom' => 'GW_PBC',            // PBCOM
        'sunsavings' => 'GW_SSB',       // Sun Savings Bank
        'speedypay' => 'GW_SPI',        // SpeedyPay
        'malayan' => 'GW_MSB',          // Malayan Bank Savings
        'maybank' => 'GW_MPI',          // Maybank
        'dumaguetebankx' => 'DCDE',     // Dumaguete Bank
        'dungganon' => 'GW_DBI',        // Dungganon Bank
        'landbank' => 'GW_LBP',         // LANDBANK / OFBank
        'guinobatan' => 'GW_RBG',       // Asenso
        'ctbc' => 'GW_CCB',             // CTBC Bank (Philippines) Corp.
        'equicom' => 'GW_EQB',          // Equicom Savings Bank
        'isla' => 'GW_IBI',             // ISLABANK
        'zybi' => 'GW_ZTI',             // JuanCash
        'cardbank' => 'GW_CRD',         // CARD Bank
        'bpi' => 'GW_BPI',              // BPI
        'bdouni' => 'GW_BDO',           // BDO Bank
        'wealth' => 'GW_WDB',           // Wealth Bank
        'ussc' => 'GW_UMS',             // USSC
        'lazada' => 'GW_APY',           // Lazada Wallet (Alipay Ph.)
        'bananapay' => 'BFB',           // BananaPay
        'producers' => 'GW_PRB',        // Producers Savings Bank Corporation
        'aub' => 'GW_AUB',              // Asia United Bank
    ];
    // 官方银行表：https://api.shijiepay.cc/assets/bank/PH.xlsx
    private $bankCodes = [
        'GCash' => 'GCash',
        'maya' => 'PayMaya',
        'QCDF' => 'QueenCityDevelopmentBank,Inc.',
        'rcbc' => 'RizalCommercialBankingCorp.',
        'mb' => 'Metrobank',
        'PSCO' => 'ProducersSavingsBank',
        'OWNB' => 'OwnBank',
        'LAUI' => 'BancoLaguna,Inc./SeabankPhilippines,Inc.',
        'GXCH' => 'G-XchangeInc./GCash',
        'GW_ZTI' => 'ZybiTechInc./JuanCash',
        'GW_WDB' => 'WealthDevelopmentBank',
        'GW_USB' => 'UCPBSavingsBank',
        'GW_UNO' => 'UNObank',
        'GW_UMS' => 'USSCMoneyServices',
        'GW_UDB' => 'UnionDigitalBank',
        'GW_UCPB' => 'UnitedCoconutPlantersBank',
        'GW_UBP' => 'UnionBankofthePhilippines',
        'GW_TPI' => 'TraxionPay/DigiCOOP/COOPNET',
        'GW_TDB' => 'TonikBank',
        'GW_TCI' => 'TayoCash',
        'GW_SSB' => 'SunSavingsBank,Inc.',
        'GW_SPY' => 'Starpay',
        'GW_SPP' => 'ShopeePay',
        'GW_SPI' => 'SpeedyPay/eMangoPay',
        'GW_SME' => 'CARDSMEBank',
        'GW_SEC' => 'SecurityBankCorporation',
        'GW_SEA' => 'Seabank',
        'GW_SCB' => 'StandardCharteredBank',
        'GW_SBA' => 'SterlingBankofAsia,Inc(ASavingsBank)',
        'GW_RCI' => 'RCBC/DiskarTech',
        'GW_RBN' => 'RobinsonsBankCorporation',
        'GW_RBG' => 'RuralBankofGuinobatan/Asenso',
        'GW_QRB' => 'QuezonCapitalRuralBank',
        'GW_QCB' => 'Queenbank',
        'GW_PVB' => 'VeteransBank',
        'GW_PTC' => 'PhilippineTrustCompany',
        'GW_PSB' => 'PhilippineSavingsBank',
        'GW_PRB' => 'ProducersBank',
        'GW_PPS' => 'PalawanPay',
        'GW_PPI' => 'MayaPhilippines,Inc./MayaWallet',
        'GW_PNS' => 'PNBSavingsBank',
        'GW_PNB' => 'PhilippineNationalBank(PNB)',
        'GW_PDX' => 'PDAX',
        'GW_PBC' => 'PhilippineBankofCommunications',
        'GW_PBB' => 'PhilippineBusinessBank,Inc.,ASavingsBank',
        'GW_PAS' => 'PacificAceSavingsBank',
        'GW_PAR' => 'PartnerRuralBank(Cotabato),Inc.',
        'GW_OPI' => 'OmniPay,Inc.',
        'GW_ONB' => 'BDONetworkBank',
        'GW_NBK' => 'Netbank',
        'GW_MYA' => 'MayaBank,Inc.',
        'GW_MSB' => 'MalayanBankSavingsandMortgageBank,Inc.',
        'GW_MPI' => 'MaybankPhilippines,Inc.',
        'GW_MET' => 'MetropolitanBankandTrustCo.',
        'GW_MCB' => 'MindanaoConsolidatedCoopBank',
        'GW_LSB' => 'LegazpiSavingsBank',
        'GW_LDB' => 'LuzonDevelopmentBank',
        'GW_LBP' => 'LandBankofThePhilippines',
        'GW_IRI' => 'I-Remit/iCASH',
        'GW_IEM' => 'Infoserve/Nationlink',
        'GW_IBI' => 'ISLABank(AThriftBank),Inc.',
        'GW_GOT' => 'GoTymeBank',
        'GW_GBY' => 'GrabPay',
        'GW_EWR' => 'EastWestRuralBank/Komo',
        'GW_EWB' => 'EastWestBankingCorporation',
        'GW_ERB' => 'EntrepreneurRuralBank,Inc./ENTRP',
        'GW_EQB' => 'EquicomSavingsBank,Inc.',
        'GW_DCP' => 'DCPay/COINS.PH',
        'GW_DBP' => 'DevelopmentBankofthePhilippines',
        'GW_DBI' => 'DungganonBank(AMicrofinanceRuralBank),Inc.',
        'GW_CRD' => 'CARDBankInc.',
        'GW_CPI' => 'CIMBPhilippines,Inc.',
        'GW_CMG' => 'CamaligBank',
        'GW_CLB' => 'CebuanaLhuillierBank/CebuanaXpress',
        'GW_CIS' => 'CISBayadCenter/Bayad',
        'GW_CCB' => 'CTBCBank(Philippines)Corporation',
        'GW_CBS' => 'ChinaBankSavings,Inc.',
        'GW_CBI' => 'CantilanBank',
        'GW_CBC' => 'ChinaBankingCorporation',
        'GW_BPI' => 'BPI/BPIFamilySavingsBank',
        'GW_BOC' => 'BankofCommerce',
        'GW_BMB' => 'BangkoMabuhay',
        'GW_BGB' => 'BanKo,ASubsidiaryofBPI',
        'GW_BDO' => 'BDOUnibank,Inc.',
        'GW_BCH' => 'BankofChina',
        'GW_AUB' => 'AsiaUnitedBankCorporation',
        'GW_APY' => 'Alipay/LazadaWallet',
        'GW_ALB' => 'AllBank(AThriftBank),Inc.',
        'GHP' => 'GpayNetworkPh,Inc./GrabPay',
        'DCDE' => 'DumagueteCityDevelopmentBank',
        'CAM' => 'CARDMRI',
        'BIU' => 'BinangonanRuralBank/BRBDigital',
        'BFB' => 'BananaFintech/BananaPay',
        'cbs' => 'ChinaBankSavings',
        'bdoui' => 'BancoDeOroUnibank,Inc(BDO)',
        'botpi' => 'BankOfThePhilippineIslands(BPI)',
        'GW_MBS' => 'MAYABUSINESS',
    ];

    public function __construct()
    {
        $matches = [];
        preg_match('/([\da-zA-Z\_]+)Controller$/', __CLASS__, $matches);
        $this->code = $matches[1];
    }

    public function PaymentExec($data, $config)
    {
        $bankCode = $this->resolveBankCode(isset($data['type']) ? $data['type'] : '', isset($data['bankname']) ? $data['bankname'] : '');
        if ($bankCode === '') return ['status' => 3, 'msg' => '支付类型或银行不支持'];
        $walletType = isset($config['appid']) && is_string($config['appid']) ? strtoupper(trim($config['appid'])) : '';
        if (!in_array($walletType, ['APY001', 'APY002'], true)) $walletType = 'APY001';
        $gateway = $this->resolveEndpoint(isset($config['exec_gateway']) ? $config['exec_gateway'] : '', self::CREATE_PATH);
        $request = [
            'mchId' => (string)$config['mch_id'],
            'mchOrderId' => (string)$data['orderid'],
            'walletType' => $walletType,
            'bankCode' => $bankCode,
            'bankOwner' => (string)$data['bankfullname'],
            'bankAccount' => (string)$data['banknumber'],
            'amount' => sprintf('%.2f', $data['money']),
            'notifyUrl' => $this->buildNotifyUrl(),
        ];
        if ($gateway === '' || $request['notifyUrl'] === '' || empty($config['mch_id']) || empty($config['signkey'])) {
            return ['status' => 0, 'msg' => '代付配置不完整'];
        }
        $request['sign'] = $this->get_sign($request, $config['signkey']);
        log_place_order($this->code, $data['orderid'] . '----提交地址', $gateway);
        log_place_order($this->code, $data['orderid'] . '----提交', json_encode($request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $beginTime = microtime(true);
        $http = $this->postJson($gateway, $request);
        $response = json_decode($http['body'], true);
        log_place_order($this->code, $data['orderid'] . '----返回', json_encode($http, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        try {
            logApiAddPayment('订单提交三方' . $this->code, __METHOD__, $data['orderid'], isset($data['out_trade_no']) ? $data['out_trade_no'] : '',
                $gateway, $request, is_array($response) ? $response : $http, floor((microtime(true) - $beginTime) * 1000), '0', '1', '2');
        } catch (\Exception $exception) {
            log_place_order($this->code, $data['orderid'] . '----日志异常', $exception->getMessage());
        }
        // 文档明确要求：网络异常及未知错误码先查单，禁止自动改派或重复打款。
        if ($http['error'] !== '' || $http['http'] !== 200 || !is_array($response) || !isset($response['code'])) {
            return ['status' => 1, 'msg' => '下单结果未知，请查单或联系上游确认，禁止改派'];
        }
        if ((string)$response['code'] === '200') return ['status' => 1, 'msg' => '申请正常'];
        if (in_array((string)$response['code'], ['401', '402', '403', '405', '406', '407', '408', '409', '410', '411', '412'], true)) {
            return ['status' => 3, 'msg' => isset($response['message']) && is_string($response['message']) ? $response['message'] : '明确拒绝下单'];
        }
        return ['status' => 1, 'msg' => '下单结果未知，请查单或联系上游确认，禁止改派'];
    }

    public function notifyurl()
    {
        $data = $this->readRequestData();
        $orderid = isset($data['mchOrderId']) && is_string($data['mchOrderId']) ? $data['mchOrderId'] : '';
        log_place_order($this->code . '_notifyurl', $orderid, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $local = $this->findOrder($orderid);
        $order = $local['order'];
        $config = $order ? M('pay_for_another')->where(['id' => $order['df_id'], 'code' => $this->code])->find() : [];
        $reply = 'fail';
        $message = '';
        if (!$order || !$config) {
            $message = '本地订单或代付配置不存在/通道不匹配';
        } elseif ($this->verifyNotifyIp(isset($config['notifyip']) ? $config['notifyip'] : '', $orderid) !== true) {
            $message = '回调IP校验失败';
        } elseif (!$this->verifySign($data, $config['signkey'])) {
            $message = '回调验签失败';
        } else {
            $mapped = $this->mapState($data);
            if ($mapped['status'] === 1) {
                $reply = 'success';
            } elseif (in_array($mapped['status'], [2, 3], true)) {
                $expected = $mapped['status'] === 2 ? '2' : '4';
                if (in_array((string)$order['status'], ['0', '1'], true)) {
                    $this->changeStatus($order['id'], $mapped['status'], ['memo' => $mapped['msg']
                        . (isset($mapped['remark']) && $mapped['remark'] !== '' ? '-' . $mapped['remark'] : '')], $local['table']);
                    $latest = $this->findOrder($orderid);
                    $order = $latest['order'];
                }
                if ($order && (string)$order['status'] === $expected) {
                    $reply = 'success';
                } else {
                    $message = '终态冲突或本地账务处理未完成';
                }
            } else {
                $message = $mapped['msg'];
            }
        }
        $this->writeNotifyLog($orderid, $data, $message !== '' ? $message : $reply);
        header('Content-Type: text/plain; charset=utf-8');
        echo $reply;
    }

    public function PaymentQuery($data, $config)
    {
        $request = ['mchId' => (string)$config['mch_id'], 'mchOrderId' => (string)$data['orderid']];
        $request['sign'] = $this->get_sign($request, $config['signkey']);
        $base = !empty($config['query_gateway']) ? $config['query_gateway'] : (isset($config['exec_gateway']) ? $config['exec_gateway'] : '');
        $http = $this->postJson($this->resolveEndpoint($base, self::QUERY_PATH), $request);
        log_place_order($this->code . '_PaymentQuery', $data['orderid'], json_encode($http, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $response = json_decode($http['body'], true);
        if ($http['error'] !== '' || $http['http'] !== 200 || !isset($response['code'], $response['data'])
            || (string)$response['code'] !== '200' || !is_array($response['data'])) {
            return ['status' => 7, 'msg' => '查询接口失败，保留原状态'];
        }
        $result = $this->mapState($response['data']);
        if ($result['status'] === 3 && $result['remark'] === '' && isset($response['message']) && is_string($response['message'])) {
            $result['remark'] = $response['message'];
        }
        return $result;
    }

    public function queryBalance2($config)
    {
        $request = ['mchId' => (string)$config['mch_id']];
        $request['sign'] = $this->get_sign($request, $config['signkey']);
        $base = !empty($config['serverreturn']) ? $config['serverreturn'] : (isset($config['exec_gateway']) ? $config['exec_gateway'] : '');
        $http = $this->postJson($this->resolveEndpoint($base, self::BALANCE_PATH), $request);
        log_place_order($this->code . '_queryBalance', '返回', json_encode($http, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $response = json_decode($http['body'], true);
        $balance = isset($response['data']['balance']) ? $response['data']['balance'] : null;
        if ($http['error'] === '' && $http['http'] === 200 && isset($response['code']) && (string)$response['code'] === '200'
            && is_scalar($balance) && is_numeric($balance) && !is_bool($balance)) {
            return ['resultCode' => '0', 'balance' => $balance, 'currency' => 'PHP'];
        }
        return ['resultCode' => '1', 'msg' => '余额查询失败'];
    }

    public function queryBalance()
    {
        if (!IS_AJAX) return;
        $config = M('pay_for_another')->where(['id' => I('post.id', 1, 'intval'), 'code' => $this->code])->find();
        if (!$config) {
            $this->ajaxReturn(['status' => 0, 'msg' => '代付配置不存在']);
            return;
        }
        $result = $this->queryBalance2($config);
        if ($result['resultCode'] !== '0') {
            $this->ajaxReturn(['status' => 0, 'msg' => $result['msg']]);
            return;
        }
        $balance = htmlspecialchars((string)$result['balance'], ENT_QUOTES, 'UTF-8');
        $html = <<<AAA
<style type="text/css">
table.hovertable {width: 300px;font-family: verdana,arial,sans-serif;font-size:11px;color:#333333;border-width: 1px;border-color: #999999;border-collapse: collapse;}
table.hovertable th {background-color:#c3dde0;border-width: 1px;padding: 8px;border-style: solid;border-color: #a9c6c9;}
table.hovertable tr {background-color:#f5f5f5;}
table.hovertable td {border-width: 1px;padding: 8px;border-style: solid;border-color: #a9c6c9;}
</style>
<table class="hovertable">
<tr><th>说明</th><th>值</th></tr>
<tr onmouseout="this.style.backgroundColor='#f5f5f5';" onmouseover="this.style.backgroundColor='#009688';"><td>可用金额</td><td><b>$balance PHP</b></td></tr>
</table>
AAA;
        $this->ajaxReturn(['status' => 1, 'msg' => '成功', 'data' => $html]);
    }

    private function mapState(array $data)
    {
        $state = isset($data['isPaid']) && is_scalar($data['isPaid']) ? (string)$data['isPaid'] : '';
        switch ($state) {
            case '0': return ['status' => 1, 'msg' => '处理中'];
            case '1': return ['status' => 2, 'msg' => '代付成功'];
            case '2': return ['status' => 3, 'msg' => '代付失败', 'remark' => isset($data['msg']) && is_string($data['msg']) ? $data['msg'] : ''];
            default: return ['status' => 7, 'msg' => '未知代付状态，保留原状态'];
        }
    }

    private function resolveBankCode($type, $bank)
    {
        if (!is_scalar($type)) return '';
        $type = strtolower(trim((string)$type));
        if ($type === 'gcash') return 'GCash';
        if ($type === 'maya') return 'maya';
        if ($type !== 'bank' || !is_scalar($bank)) return '';
        $bank = trim((string)$bank);
        $alias = strtolower($bank);
        if (isset($this->bankCodeArr[$alias])) return $this->bankCodeArr[$alias];
        foreach ($this->bankCodes as $code => $name) {
            if (strcasecmp($bank, $code) === 0 || strcasecmp($bank, $name) === 0) return $code;
        }
        return '';
    }

    private function get_sign(array $data, $key)
    {
        unset($data['sign'], $data['pay_md5sign'], $data['key']);
        ksort($data, SORT_STRING);
        $parts = [];
        foreach ($data as $name => $value) {
            if ($value === '' || $value === null) continue;
            if (!is_scalar($value)) return '';
            $parts[] = $name . '=' . (is_bool($value) ? ($value ? 'true' : 'false') : (string)$value);
        }
        $parts[] = 'key=' . $key;
        return md5(implode('&', $parts));
    }

    private function verifySign(array $data, $key)
    {
        return isset($data['sign']) && is_string($data['sign']) && preg_match('/^[a-fA-F0-9]{32}$/D', $data['sign'])
            && hash_equals($this->get_sign($data, $key), strtolower($data['sign']));
    }

    private function findOrder($orderid)
    {
        if (!preg_match('/^[a-zA-Z]\d{8}[a-zA-Z0-9_-]*$/D', (string)$orderid)) return ['order' => [], 'table' => ''];
        $model = D('Wttklist');
        $table = $model->getRealTableName(date('Ymd', strtotime(substr($orderid, 1, 8))));
        return ['order' => (array)$model->table($table)->where(['orderid' => $orderid])->find(), 'table' => $table];
    }

    protected function readRequestData()
    {
        $data = json_decode(file_get_contents('php://input'), true);
        return is_array($data) ? $data : [];
    }

    private function resolveEndpoint($gateway, $path)
    {
        $parts = parse_url(trim((string)$gateway));
        if (!$parts || empty($parts['host']) || empty($parts['scheme']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) return '';
        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path;
    }

    private function buildNotifyUrl()
    {
        $domain = trim((string)C('NOTIFY_DOMAIN'));
        if ($domain === '') $domain = trim((string)C('DOMAIN'));
        if ($domain === '') return '';
        $base = preg_match('#^https?://#i', $domain) ? $domain : 'https://' . $domain;
        return rtrim($base, '/') . '/Payment_' . $this->code . '_notifyurl.html';
    }

    protected function postJson($url, array $data)
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($url === '' || $json === false) return ['body' => '', 'error' => '请求地址或参数无效', 'http' => 0];
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 40,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_FOLLOWLOCATION => false]);
        $body = curl_exec($curl);
        $result = ['body' => $body === false ? '' : $body, 'error' => curl_error($curl), 'http' => (int)curl_getinfo($curl, CURLINFO_HTTP_CODE)];
        curl_close($curl);
        return $result;
    }

    private function writeNotifyLog($orderid, array $data, $message)
    {
        log_place_order($this->code . '_notifyurl', $orderid . '----处理结果', $message);
        try { logApiAddNotify($orderid, 1, $data, $message); } catch (\Exception $exception) {}
    }
}
