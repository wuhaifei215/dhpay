<?php

namespace Payment\Controller;

class NuPaPayIdrDFController extends PaymentController
{
    private const CREATE_PATH = '/api/xd/paymentOrder';
    private const QUERY_PATH = '/api/xd/queryDfOrder';
    private const BALANCE_PATH = '/api/xd/balanceQuery';

    private $code = 'NuPaPayIdrDF';

    // 来源：payout_bank_codes_javo88_20261023_125133.xlsx；仅允许表内编码。
    private $bankCodes = [
        'IDRBANK001' => 'MANDIRI',
        'IDRBANK002' => 'BANK BRI',
        'IDRBANK003' => 'BANK BNI',
        'IDRBANK004' => 'BANK BCA',
        'IDRBANK005' => 'BANK UOB INDONESIA',
        'IDRBANK006' => 'BANK BRI SYARIAH',
        'IDRBANK007' => 'BANK DANAMON',
        'IDRBANK008' => 'BANK SYARIAH MANDIRI',
        'IDRBANK009' => 'PERMATA BANK',
        'IDRBANK010' => 'BANK MAYBANK',
        'IDRBANK011' => 'BANK PANIN',
        'IDRBANK012' => 'BANK CIMB NIAGA',
        'IDRBANK013' => 'BANK ARTA NIAGA KENCANA',
        'IDRBANK014' => 'BANK BUANA IND',
        'IDRBANK015' => 'BANK LIPPO',
        'IDRBANK016' => 'BANK NISP',
        'IDRBANK017' => 'CITIBANK',
        'IDRBANK018' => 'JP. MORGAN CHASE BANK',
        'IDRBANK019' => 'BANK OF AMERICA',
        'IDRBANK020' => 'ING INDONESIA BANK',
        'IDRBANK021' => 'BANK MULTICOR TBK.',
        'IDRBANK022' => 'BANK ARTHA GRAHA',
        'IDRBANK023' => 'BANK CREDIT AGRICOLE INDOSUEZ',
        'IDRBANK024' => 'THE BANGKOK BANK COMP. LTD',
        'IDRBANK025' => 'THE BANK OF TOKYO MITSUBISHI UFJ LTD',
        'IDRBANK026' => 'BANK SUMITOMO MITSUI INDONESIA',
        'IDRBANK027' => 'BANK DBS INDONESIA',
        'IDRBANK028' => 'BANK RESONA PERDANIA',
        'IDRBANK029' => 'BANK MIZUHO INDONESIA',
        'IDRBANK030' => 'STANDARD CHARTERED BANK',
        'IDRBANK031' => 'BANK ABN AMRO',
        'IDRBANK032' => 'BANK KEPPEL TATLEE BUANA',
        'IDRBANK033' => 'BANK CAPITAL INDONESIA, TBK.',
        'IDRBANK034' => 'BANK BNP PARIBAS INDONESIA',
        'IDRBANK035' => 'KOREA EXCHANGE BANK DANAMON',
        'IDRBANK036' => 'RABOBANK INTERNASIONAL INDONESIA',
        'IDRBANK037' => 'ANZ PANIN BANK',
        'IDRBANK038' => 'DEUTSCHE BANK AG.',
        'IDRBANK039' => 'BANK WOORI INDONESIA',
        'IDRBANK040' => 'BANK OF CHINA LIMITED',
        'IDRBANK041' => 'BANK BUMI ARTA',
        'IDRBANK042' => 'BANK EKONOMI',
        'IDRBANK043' => 'BANK ANTARDAERAH',
        'IDRBANK044' => 'BANK HAGA',
        'IDRBANK045' => 'BANK IFI',
        'IDRBANK046' => 'BANK MAYAPADA',
        'IDRBANK047' => 'BANK DKI',
        'IDRBANK048' => 'BPD DIY',
        'IDRBANK049' => 'BANK JATENG',
        'IDRBANK050' => 'BANK JATIM',
        'IDRBANK051' => 'BPD JAMBI',
        'IDRBANK052' => 'BPD ACEH',
        'IDRBANK053' => 'BANK SUMUT',
        'IDRBANK054' => 'BANK NAGARI',
        'IDRBANK055' => 'BANK RIAU',
        'IDRBANK056' => 'BANK SUMSEL',
        'IDRBANK057' => 'BANK LAMPUNG',
        'IDRBANK058' => 'BPD KALSEL',
        'IDRBANK059' => 'BPD KALIMANTAN BARAT',
        'IDRBANK060' => 'BPD KALTIM',
        'IDRBANK061' => 'BPD KALTENG',
        'IDRBANK062' => 'BPD SULSEL',
        'IDRBANK063' => 'BANK SULUT',
        'IDRBANK064' => 'BPD NTB',
        'IDRBANK065' => 'BPD BALI',
        'IDRBANK066' => 'BANK NTT',
        'IDRBANK067' => 'BANK MALUKU',
        'IDRBANK068' => 'BPD PAPUA',
        'IDRBANK069' => 'BANK BENGKULU',
        'IDRBANK070' => 'BPD SULAWESI TENGAH',
        'IDRBANK071' => 'BANK SULTRA',
        'IDRBANK072' => 'BANK NUSANTARA PARAHYANGAN',
        'IDRBANK073' => 'BANK SWADESI',
        'IDRBANK074' => 'BANK MUAMALAT',
        'IDRBANK075' => 'BANK MESTIKA',
        'IDRBANK076' => 'BANK METRO EXPRESS',
        'IDRBANK077' => 'BANK MASPION',
        'IDRBANK078' => 'BANK HAGAKITA',
        'IDRBANK079' => 'BANK GANESHA',
        'IDRBANK080' => 'BANK WINDU KENTJANA',
        'IDRBANK081' => 'BANK HARMONI INTERNATIONAL',
        'IDRBANK082' => 'BANK KESAWAN',
        'IDRBANK083' => 'BANK TABUNGAN NEGARA (PERSERO)',
        'IDRBANK084' => 'BANK HIMPUNAN SAUDARA 1906, TBK.',
        'IDRBANK085' => 'BANK TABUNGAN PENSIUNAN NASIONAL',
        'IDRBANK086' => 'BANK SWAGUNA',
        'IDRBANK087' => 'BANK MEGA',
        'IDRBANK088' => 'BANK BUKOPIN',
        'IDRBANK089' => 'BANK BISNIS INTERNASIONAL',
        'IDRBANK090' => 'BANK JASA JAKARTA',
        'IDRBANK091' => 'BANK BUMIPUTERA',
        'IDRBANK092' => 'BANK YUDHA BHAKTI',
        'IDRBANK093' => 'BANK MITRANIAGA',
        'IDRBANK094' => 'BANK AGRO NIAGA',
        'IDRBANK095' => 'BANK INDOMONEX',
        'IDRBANK096' => 'BANK ROYAL INDONESIA',
        'IDRBANK097' => 'BANK SYARIAH MEGA',
        'IDRBANK098' => 'BANK INA PERDANA',
        'IDRBANK099' => 'PRIMA MASTER BANK',
        'IDRBANK100' => 'BANK PERSYARIKATAN INDONESIA',
        'IDRBANK103' => 'BANK AKITA',
        'IDRBANK104' => 'BANK ALADIN SYARIAH',
        'IDRBANK105' => 'BANK AMAR INDONESIA',
        'IDRBANK107' => 'BANK ANZ INDONESIA',
        'IDRBANK108' => 'BANK ARTOS INDONESIA',
        'IDRBANK109' => 'BANK BCA SYARIAH',
        'IDRBANK111' => 'BANK INDEX SELINDO',
        'IDRBANK112' => 'BANK JABAR DAN BANTEN',
        'IDRBANK113' => 'BANK BJB SYARIAH',
        'IDRBANK114' => 'BANK KESEJAHTERAAN EKONOMI',
        'IDRBANK115' => 'BANK NEO COMMERCE',
        'IDRBANK116' => 'BANK BNI SYARIAH',
        'IDRBANK117' => 'BANK OF INDIA INDONESIA',
        'IDRBANK118' => 'BANK PURBA DANARTA',
        'IDRBANK119' => 'BANK ACEH SYARIAH',
        'IDRBANK120' => 'BPD BANTEN',
        'IDRBANK121' => 'BANK BPD JATENG UUS',
        'IDRBANK122' => 'BANK BPD KALBAR SYARIAH',
        'IDRBANK123' => 'BANK BPD KALSEL SYARIAH',
        'IDRBANK124' => 'BANK BPD KALTIM SYARIAH',
        'IDRBANK126' => 'BANK BPD SUMATERA SELATAN SYARIAH',
        'IDRBANK127' => 'BANK BPD SUMUT UNIT SYARIAH',
        'IDRBANK128' => 'BANK BPD YOGYAKARTA SYARIAH',
        'IDRBANK129' => 'BPR KS',
        'IDRBANK130' => 'BANK SYARIAH INDONESIA',
        'IDRBANK131' => 'BANK BTN SYARIAH',
        'IDRBANK132' => 'CENTRATAMA NASIONAL BANK',
        'IDRBANK133' => 'BANK CTBC INDONESIA',
        'IDRBANK134' => 'BANK CHINA CONSTRUCTION INDONESIA',
        'IDRBANK135' => 'BANK COMMONWEALTH',
        'IDRBANK136' => 'BANK EKSPOR INDONESIA',
        'IDRBANK137' => 'BANK FAMA INTERNASIONAL',
        'IDRBANK138' => 'BANK HARDA INTERNASIONAL',
        'IDRBANK140' => 'HSBC INDONESIA',
        'IDRBANK141' => 'BANK ICBC INDONESIA',
        'IDRBANK143' => 'BANK JTRUST',
        'IDRBANK144' => 'BANK KEB HANA',
        'IDRBANK146' => 'BANK MANDIRI TASPEN POS',
        'IDRBANK147' => 'BANK MULTI ARTA SENTOSA',
        'IDRBANK148' => 'BANK MAYORA INDONESIA',
        'IDRBANK149' => 'BANK MERINCORP',
        'IDRBANK150' => 'BANK MUFG LTD',
        'IDRBANK152' => 'BANK NATIONAL NOBU',
        'IDRBANK153' => 'OCBC INDONESIA',
        'IDRBANK155' => 'BANK SAHABAT SAMPOERNA',
        'IDRBANK156' => 'BANK SEABANK INDONESIA',
        'IDRBANK157' => 'BANK SHINHAN INDONESIA',
        'IDRBANK158' => 'BANK SINARMAS',
        'IDRBANK160' => 'BANK SYARIAH BUKOPIN',
        'IDRBANK161' => 'BANK VICTORIA INTERNATIONAL',
        'IDRBANK162' => 'BANK DIPO INTERNATIONAL',
        'IDRBANK163' => 'BANK NOBU',
        'IDRBANK164' => 'BANK EKSEKUTIF',
        'IDRBANK165' => 'BANK SINAR HARAPAN BALI',
        'IDRBANK166' => 'BANK FINCONESIA',
        'IDRBANK167' => 'BANK MAYBANK INDOCORP',
        'IDRBANK168' => 'BANK CHINA TRUST INDONESIA',
        'IDRBANK169' => 'BANK ANDARA',
        'IDRBANK170' => 'BANK PANIN DUBAI SYARIAH',
        'IDRBANK171' => 'BANK DINAR INDONESIA',
        'IDRBANK172' => 'BANK PERMATA SYARIAH',
        'IDRBANK173' => 'BANK JAMBI SYARIAH',
        'IDRBANK174' => 'BANK RIAU SYARIAH',
        'IDRBANK175' => 'BANK KALBAR',
        'IDRBANK176' => 'BANK SULSELBAR',
        'IDRBANK177' => 'BANK NTB SYARIAH',
        'IDRBANK178' => 'BANK SULTENG',
        'IDRBANK179' => 'BANK BANTEN',
        'IDRBANK180' => 'BANK SHINHAN',
        'IDRBANK181' => 'BANK QNB INDONESIA',
        'IDRBANK182' => 'BANK BTN',
        'IDRBANK183' => 'BANK BTPN',
        'IDRBANK184' => 'BANK VICTORIA SYARIAH',
        'IDRBANK185' => 'BANK MNC INTERNATIONAL',
        'IDRBANK186' => 'BANK RAKYAT INDONESIA AGRONIAGA',
        'IDRBANK187' => 'BANK SBI INDONESIA (INDOMONEX)',
        'IDRBANK188' => 'BANK PANIN SYARIAH',
        'IDRBANK189' => 'BANK BTPN SYARIAH',
        'IDRBANK190' => 'BANK MULTIARTA SENTOSA',
        'IDRBANK191' => 'CNB',
        'IDRBANK192' => 'BANK MANTAP',
        'IDRBANK193' => 'IBK',
        'IDRBANK194' => 'BANK NEGARA INDONESIA (PERSERO)',
        'IDRBANK195' => 'BANK CENTRAL ASIA TBK.',
        'IDRBANK196' => 'BANK IBK INDONESIA TBK',
        'IDRBANK197' => 'BANK OKE INDONESIA, TBK',
        'IDRBANK198' => 'BANK PEMBANGUNAN DAERAH BALI',
        'IDRBANK199' => 'BANK PEMBANGUNAN DAERAH KALSEL',
        'IDRBANK200' => 'BANK PEMBANGUNAN DAERAH SUMATERA BARAT',
        'IDRBANK201' => 'BPD BENGKULU',
        'IDRBANK202' => 'BANK PEMBANGUNAN DAERAH PAPUA',
        'IDRBANK203' => 'Bank Pembangunan Daerah (BPD DIY)',
        'IDRBANK204' => 'BANK NEGARA INDONESIA',
        'IDRBANK205' => 'BANK CCB INDONESIA',
        'IDRBANK206' => 'BANK NATIONALNOBU',
        'IDRBANK207' => 'BANK OK INDONESIA',
        'IDRBANK208' => 'PT. BANK SINAR HARAPAN BALI',
        'IDRBANK209' => 'BPD BJB',
        'IDRBANK210' => 'BPD SUMATERA UTARA',
        'IDRBANK211' => 'BPD SUMBAR',
        'IDRBANK212' => 'BPD NUSA TENGGARA BARAT',
        'IDRBANK213' => 'BPD NUSA TENGGARA TIMUR',
        'IDRBANK214' => 'BPD SULAWESI TENGGARA',
        'IDRBANK215' => 'PT. BANK JAGO TBK UUS',
        'IDRBANK216' => 'PT. BANK DANAMON INDONESIA UUS',
        'IDRBANK217' => 'PT. BANK SINARMAS TBK. - UUS',
        'IDRBANK218' => 'PT. BANK PERMATA,TBK UUS',
        'IDRBANK219' => 'PT. BPD RIAU KEPRI SYARIAH',
        'IDRBANK220' => 'PT. BANK DKI UUS',
        'IDRBANK221' => 'PT. BPD JAWA TIMUR UUS',
        'IDRBANK222' => 'PT. KSEI',
        'IDRBANK223' => 'PT. BANK SYARIAH INDONESIA',
        'IDRBANK224' => 'PT. BANK PANIN DUBAI SYARIAH',
        'IDRBANK225' => 'PT AIRPAY INTERNATIONAL',
        'IDRBANK226' => 'PT. BANK VICTORIA INTERNATIONAL',
        'IDRBANK227' => 'PT. BANK SULSELBAR UUS',
        'IDRBANK228' => 'PT BANK KB BUKOPIN SYARIAH',
        'IDRBANK229' => 'PT. BANK COMMONWEALTH',
        'IDRBANK230' => 'PT. BANK OCBC NISP UUS',
        'IDRBANK231' => 'PT. BANK ACEH SYARIAH',
        'IDRBANK232' => 'PT. ESPAY DEBIT INDONESIA KOE',
        'IDRBANK233' => 'PT BPD SULAWESI TENGAH',
        'IDRBANK234' => 'PT BANK JTRUST INDONESIA, TBK',
        'IDRBANK235' => 'PT OKE INDONESIA TBK',
        'IDRBANK236' => 'PT. BANK MIZUHO INDONESIA',
        'IDRBANK237' => 'KC JPMORGAN CHASE BANK, N.A',
        'IDRBANK238' => 'BANK OF AMERICA, N.A',
        'IDRBANK239' => 'PT. BPD KALTIM DAN KALTARA',
        'IDRBANK240' => 'PT. BANK ALADIN SYARIAH TBK',
        'IDRBANK241' => 'PT. BPD BENGKULU',
        'IDRBANK242' => 'PT. BANK IBK INDONESIA, TBK',
        'IDRBANK243' => 'PT. BPD MALUKU DAN MALUKU UTARA',
        'IDRBANK244' => 'PT. BPD SUMATERA UTARA',
        'IDRBANK245' => 'PT. BANK QNB INDONESIA TBK',
        'IDRBANK246' => 'PT. BPD SULAWESI TENGGARA',
        'IDRBANK247' => 'PT. BPD SULUT GORONTALO',
        'IDRBANK248' => 'PT BPD LAMPUNG',
        'IDRBANK249' => 'PT. BPD JAMBI UUS',
        'IDRBANK250' => 'PT. BPD JAMBI',
        'IDRBANK251' => 'PT. BPD KALIMANTAN TENGAH',
        'IDRBANK252' => 'PT. BANK BTPN SYARIAH TBK',
        'IDRBANK253' => 'PT. BANK OF CHINA (HONG KONG)',
        'IDRBANK254' => 'BANK INDONESIA',
        'IDRBANK255' => 'PT BANK KB BUKOPIN, TBK',
        'IDRBANK256' => 'BANK SHINHAN',
    ];

    // 对外银行编号（Apifox）=> NuPaPay银行编码，按银行名称对应。
    private $bankCodeMap = [
        '9164' => 'IDRBANK019',
        '9163' => 'IDRBANK023',
        '9162' => 'IDRBANK024',
        '9161' => 'IDRBANK026',
        '9160' => 'IDRBANK028',
        '9159' => 'IDRBANK029',
        '9158' => 'IDRBANK031',
        '9157' => 'IDRBANK032',
        '9156' => 'IDRBANK038',
        '9155' => 'IDRBANK043',
        '9154' => 'IDRBANK044',
        '9153' => 'IDRBANK072',
        '9152' => 'IDRBANK073',
        '9151' => 'IDRBANK076',
        '9150' => 'IDRBANK078',
        '9149' => 'IDRBANK081',
        '9148' => 'IDRBANK089',
        '9147' => 'IDRBANK092',
        '9146' => 'IDRBANK186',
        '9145' => 'IDRBANK097',
        '9144' => 'IDRBANK099',
        '9143' => 'IDRBANK100',
        '9142' => 'IDRBANK103',
        '9141' => 'IDRBANK118',
        '9140' => 'IDRBANK147',
        '9139' => 'IDRBANK164',
        '9138' => 'IDRBANK137',
        '9137' => 'IDRBANK165',
        '9136' => 'IDRBANK166',
        '9135' => 'IDRBANK149',
        '9134' => 'IDRBANK168',
        '9133' => 'IDRBANK136',
        '9132' => 'IDRBANK115',
        '9131' => 'IDRBANK187',
        '9129' => 'IDRBANK169',
        '9128' => 'IDRBANK105',
        '9127' => 'IDRBANK024',
        '9126' => 'IDRBANK120',
        '9125' => 'IDRBANK097',
        '9123' => 'IDRBANK134',
        '9122' => 'IDRBANK104',
        '9121' => 'IDRBANK105',
        '9120' => 'IDRBANK130',
        '9111' => 'IDRBANK135',
        '9110' => 'IDRBANK133',
        '9109' => 'IDRBANK193',
        '9101' => 'IDRBANK129',
        '9099' => 'IDRBANK138',
        '9098' => 'IDRBANK161',
        '9097' => 'IDRBANK132',
        '9096' => 'IDRBANK164',
        '9095' => 'IDRBANK111',
        '9094' => 'IDRBANK148',
        '9093' => 'IDRBANK147',
        '9092' => 'IDRBANK189',
        '9091' => 'IDRBANK108',
        '9090' => 'IDRBANK109',
        '9089' => 'IDRBANK156',
        '9088' => 'IDRBANK171',
        '9086' => 'IDRBANK155',
        '9085' => 'IDRBANK160',
        '9084' => 'IDRBANK188',
        '9083' => 'IDRBANK098',
        '9082' => 'IDRBANK097',
        '9081' => 'IDRBANK163',
        '9080' => 'IDRBANK096',
        '9079' => 'IDRBANK095',
        '9078' => 'IDRBANK094',
        '9077' => 'IDRBANK092',
        '9076' => 'IDRBANK185',
        '9075' => 'IDRBANK144',
        '9074' => 'IDRBANK090',
        '9073' => 'IDRBANK008',
        '9072' => 'IDRBANK088',
        '9071' => 'IDRBANK087',
        '9070' => 'IDRBANK113',
        '9069' => 'IDRBANK006',
        '9068' => 'IDRBANK184',
        '9066' => 'IDRBANK085',
        '9065' => 'IDRBANK084',
        '9064' => 'IDRBANK182',
        '9063' => 'IDRBANK181',
        '9062' => 'IDRBANK141',
        '9061' => 'IDRBANK079',
        '9060' => 'IDRBANK077',
        '9059' => 'IDRBANK158',
        '9058' => 'IDRBANK075',
        '9057' => 'IDRBANK074',
        '9056' => 'IDRBANK117',
        '9055' => 'IDRBANK034',
        '9054' => 'IDRBANK071',
        '9053' => 'IDRBANK178',
        '9052' => 'IDRBANK069',
        '9051' => 'IDRBANK068',
        '9050' => 'IDRBANK067',
        '9049' => 'IDRBANK066',
        '9048' => 'IDRBANK065',
        '9047' => 'IDRBANK064',
        '9046' => 'IDRBANK063',
        '9045' => 'IDRBANK176',
        '9044' => 'IDRBANK061',
        '9043' => 'IDRBANK060',
        '9042' => 'IDRBANK059',
        '9041' => 'IDRBANK058',
        '9040' => 'IDRBANK057',
        '9039' => 'IDRBANK056',
        '9038' => 'IDRBANK055',
        '9037' => 'IDRBANK054',
        '9036' => 'IDRBANK053',
        '9035' => 'IDRBANK052',
        '9034' => 'IDRBANK051',
        '9033' => 'IDRBANK050',
        '9032' => 'IDRBANK049',
        '9031' => 'IDRBANK048',
        '9030' => 'IDRBANK047',
        '9029' => 'IDRBANK112',
        '9028' => 'IDRBANK046',
        '9027' => 'IDRBANK143',
        '9026' => 'IDRBANK045',
        '9025' => 'IDRBANK036',
        '9024' => 'IDRBANK043',
        '9023' => 'IDRBANK042',
        '9022' => 'IDRBANK041',
        '9021' => 'IDRBANK040',
        '9020' => 'IDRBANK107',
        '9019' => 'IDRBANK033',
        '9018' => 'IDRBANK030',
        '9017' => 'IDRBANK027',
        '9016' => 'IDRBANK025',
        '9015' => 'IDRBANK140',
        '9014' => 'IDRBANK022',
        '9013' => 'IDRBANK080',
        '9012' => 'IDRBANK017',
        '9011' => 'IDRBANK016',
        '9010' => 'IDRBANK005',
        '9009' => 'IDRBANK012',
        '9008' => 'IDRBANK011',
        '9007' => 'IDRBANK010',
        '9006' => 'IDRBANK004',
        '9005' => 'IDRBANK009',
        '9004' => 'IDRBANK007',
        '9003' => 'IDRBANK003',
        '9002' => 'IDRBANK001',
        '9001' => 'IDRBANK002',
    ];

    public function __construct()
    {
        parent::__construct();
    }

    // 沿用InrInPayDF入口和本地返回状态，金额单位为IDR。
    public function PaymentExec($data, $config)
    {
        $type = isset($data['type']) ? strtolower(trim((string)$data['type'])) : '';
        if ($type !== 'bank') {
            return ['status' => 3, 'msg' => '印尼代付仅支持Bank银行转账'];
        }
        $bankCode = $this->resolveBankCode(isset($data['bankname']) ? $data['bankname'] : '');
        if ($bankCode === '') {
            return ['status' => 3, 'msg' => '不支持该银行编号'];
        }
        $extends = isset($data['extends']) && is_array($data['extends']) ? $data['extends']
            : json_decode(isset($data['extends']) ? (string)$data['extends'] : '', true);
        $extends = is_array($extends) ? $extends : [];
        // CreateDF已将base64扩展参数解码为JSON；APPID/APPSECRET可配置固定phone/email。
        $phone = $this->normalizePhone(isset($extends['phone']) ? $extends['phone'] : (isset($config['appid']) ? $config['appid'] : ''));
        $email = isset($extends['email']) ? $extends['email'] : (isset($config['appsecret']) ? $config['appsecret'] : '');
        $email = is_string($email) ? trim($email) : '';
        if ($phone === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['status' => 0, 'msg' => '需要extends.phone/email，或在通道APPID/APPSECRET配置联系电话和邮箱'];
        }
        if (empty($data['orderid']) || empty($data['banknumber']) || empty($data['bankfullname'])
            || !isset($data['money']) || !$this->validAmount($data['money']) || bccomp((string)$data['money'], '0', 2) <= 0) {
            return ['status' => 0, 'msg' => '缺少有效的订单号、金额、收款账号或姓名'];
        }
        $gateway = $this->resolveEndpoint(isset($config['exec_gateway']) ? $config['exec_gateway'] : '', self::CREATE_PATH);
        $notifyUrl = $this->buildNotifyUrl();
        if ($gateway === '' || $notifyUrl === '' || empty($config['mch_id']) || empty($config['signkey'])) {
            return ['status' => 0, 'msg' => '代付配置不完整'];
        }
        $request = [
            'merchantOrderNo' => (string)$data['orderid'],
            'merchantNo' => (string)$config['mch_id'],
            'orderAmount' => sprintf('%.2f', $data['money']),
            'bankAccount' => (string)$data['banknumber'],
            'bankCode' => $bankCode,
            'payeeName' => (string)$data['bankfullname'],
            'phone' => $phone,
            'email' => $email,
            'notifyUrl' => $notifyUrl,
            'transactionType' => 'PAY',
        ];
        $request['sign'] = $this->sign($request, $config['signkey']);
        log_place_order($this->code, $data['orderid'] . '----提交地址', $gateway);
        log_place_order($this->code, $data['orderid'] . '----提交', json_encode($request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $beginTime = microtime(true);
        $http = $this->postJson($gateway, $request);
        log_place_order($this->code, $data['orderid'] . '----返回', json_encode($http, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $response = json_decode($http['body'], true);
        try {
            logApiAddPayment('订单提交上游' . $this->code, __METHOD__, $data['orderid'], isset($data['out_trade_no']) ? $data['out_trade_no'] : '',
                $gateway, $request, is_array($response) ? $response : $http, floor((microtime(true) - $beginTime) * 1000), '0', '1', '2');
        } catch (\Exception $exception) {
            log_place_order($this->code, $data['orderid'] . '----日志异常', $exception->getMessage());
        }
        // 超时、网关错误、非明确失败JSON均保持处理中，防止重复打款或自动改派。
        if ($http['error'] !== '' || $http['http'] !== 200 || !is_array($response)) {
            return ['status' => 1, 'msg' => '下单结果未知，请查单或联系上游确认，禁止改派'];
        }
        if (isset($response['code'], $response['success']) && (string)$response['code'] === '200'
            && $response['success'] === true && !empty($response['result']['orderNo'])) {
            return ['status' => 1, 'msg' => '申请成功'];
        }
        if (isset($response['code'], $response['success']) && $response['success'] === false && (string)$response['code'] !== '200') {
            return ['status' => 3, 'msg' => isset($response['message']) && is_string($response['message']) ? trim(str_ireplace('NuPaPay', '', $response['message'])) : '明确拒绝下单'];
        }
        return ['status' => 1, 'msg' => '下单结果未知，请查单确认，禁止改派'];
    }

    public function notifyurl()
    {
        $response = $this->readRequestData();
        $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        $orderid = isset($data['merchOrderNo']) && is_string($data['merchOrderNo']) ? $data['merchOrderNo'] : '';
        log_place_order($this->code . '_notifyurl', $orderid, json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $local = $this->findOrder($orderid);
        $order = $local['order'];
        $config = $order ? M('pay_for_another')->where(['id' => $order['df_id'], 'code' => $this->code])->find() : [];
        $reply = 'fail';
        $message = '';
        if (!$order || !$config) {
            $message = '本地订单或代付配置不存在/通道不匹配';
        } elseif ($this->verifyNotifyIp(isset($config['notifyip']) ? $config['notifyip'] : '', $orderid) !== true) {
            $message = 'IP异常:' . $this->getClientIp();
        } elseif (!isset($response['code']) || (string)$response['code'] !== '0') {
            $message = '回调code异常';
        } elseif (!$this->validOrderData($data, $order, $config, 'merchOrderNo')) {
            $message = '回调验签、商户号、订单号或金额校验失败';
        } else {
            $mapped = $this->mapState($data);
            if ($mapped['status'] === 1) {
                $reply = 'success';
            } elseif (in_array($mapped['status'], [2, 3], true)) {
                $expected = $mapped['status'] === 2 ? '2' : '4';
                if (in_array((string)$order['status'], ['0', '1'], true)) {
                    $this->changeStatus($order['id'], $mapped['status'], ['memo' => $mapped['msg']
                        . (isset($mapped['remark']) ? '-' . $mapped['remark'] : '')], $local['table']);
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
        $this->writeNotifyLog($orderid, $response, $message !== '' ? $message : $reply);
        header('Content-Type: text/plain; charset=utf-8');
        echo $reply;
    }

    public function PaymentQuery($data, $config)
    {
        $request = ['orderNo' => (string)$data['orderid'], 'merchNo' => (string)$config['mch_id']];
        $request['sign'] = $this->sign($request, $config['signkey']);
        $base = !empty($config['query_gateway']) ? $config['query_gateway'] : (isset($config['exec_gateway']) ? $config['exec_gateway'] : '');
        $http = $this->postJson($this->resolveEndpoint($base, self::QUERY_PATH), $request);
        log_place_order($this->code . '_PaymentQuery', $data['orderid'], json_encode($http, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $response = json_decode($http['body'], true);
        $result = isset($response['result']) && is_array($response['result']) ? $response['result'] : [];
        if ($http['error'] !== '' || $http['http'] !== 200 || !isset($response['code']) || (string)$response['code'] !== '200'
            || !$this->validOrderData($result, $data, $config, 'orderNo')) {
            return ['status' => 7, 'msg' => '查单失败或验签/订单校验失败，保留原状态'];
        }
        return $this->mapState($result);
    }

    public function queryBalance2($config)
    {
        $request = ['merchNo' => (string)$config['mch_id']];
        $request['sign'] = $this->sign($request, $config['signkey']);
        $base = !empty($config['serverreturn']) ? $config['serverreturn'] : (isset($config['exec_gateway']) ? $config['exec_gateway'] : '');
        $http = $this->postJson($this->resolveEndpoint($base, self::BALANCE_PATH), $request);
        log_place_order($this->code . '_queryBalance', '返回', json_encode($http, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $response = json_decode($http['body'], true);
        if ($http['error'] === '' && $http['http'] === 200 && isset($response['code'], $response['result'])
            && (string)$response['code'] === '200' && $this->validAmount($response['result'])) {
            return ['resultCode' => '0', 'balance' => $response['result'], 'currency' => 'IDR'];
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
<tr onmouseout="this.style.backgroundColor='#f5f5f5';" onmouseover="this.style.backgroundColor='#009688';"><td>可用金额</td><td><b>$balance IDR</b></td></tr>
</table>
AAA;
        $this->ajaxReturn(['status' => 1, 'msg' => '成功', 'data' => $html]);
    }

    private function validOrderData(array $data, array $order, array $config, $orderField)
    {
        return $this->verifySign($data, $config['signkey'])
            && isset($data[$orderField], $data['merchNo'], $data['amount'], $data['orderState'], $order['money'])
            && (string)$data[$orderField] === (string)$order['orderid']
            && (string)$data['merchNo'] === (string)$config['mch_id']
            && $this->validAmount($data['amount']) && $this->validAmount($order['money'])
            && bccomp((string)$data['amount'], (string)$order['money'], 2) === 0;
    }

    private function mapState(array $data)
    {
        switch ((string)$data['orderState']) {
            case '0': return ['status' => 2, 'msg' => '代付成功'];
            case '1': return ['status' => 3, 'msg' => '代付失败', 'remark' => isset($data['msg']) && is_string($data['msg']) ? $data['msg'] : ''];
            case '2': return ['status' => 1, 'msg' => '代付处理中'];
            // 不能使用普通失败退款覆盖已结算订单，冲正交给人工核账。
            case '3': return ['status' => 7, 'msg' => '代付冲正，请核对上游最终状态及账务'];
            default: return ['status' => 7, 'msg' => '未知代付状态，保留原状态'];
        }
    }

    private function resolveBankCode($bank)
    {
        $bank = strtoupper(trim((string)$bank));
        if (isset($this->bankCodeMap[$bank])) return $this->bankCodeMap[$bank];
        if (isset($this->bankCodes[$bank])) return $bank;
        // 兼容直接提交银行名称；不做模糊匹配，避免相近银行/伊斯兰支行混用。
        foreach ($this->bankCodes as $code => $description) {
            if ($bank === strtoupper($description)) return $code;
        }
        return '';
    }

    private function sign(array $data, $key, $nonEmptyOnly = false)
    {
        unset($data['sign']);
        ksort($data, SORT_STRING);
        $parts = [];
        foreach ($data as $name => $value) {
            if ($nonEmptyOnly && ($value === '' || $value === null)) continue;
            if ($value !== null && !is_scalar($value)) return '';
            $value = is_bool($value) ? ($value ? 'true' : 'false') : (string)$value;
            $parts[] = $name . '=' . $value;
        }
        return strtoupper(md5(implode('&', $parts) . $key));
    }

    private function verifySign(array $data, $key)
    {
        return isset($data['sign']) && is_string($data['sign']) && preg_match('/^[a-fA-F0-9]{32}$/D', $data['sign'])
            && hash_equals($this->sign($data, $key, true), strtoupper($data['sign']));
    }

    private function validAmount($amount)
    {
        return is_scalar($amount) && preg_match('/^\d+(?:\.\d{1,2})?$/D', (string)$amount);
    }

    private function normalizePhone($phone)
    {
        if (!is_scalar($phone)) return '';
        $phone = preg_replace('/[\s()-]+/', '', trim((string)$phone));
        if (strpos($phone, '+') === 0) $phone = substr($phone, 1);
        if (strpos($phone, '08') === 0) $phone = '62' . substr($phone, 1);
        return preg_match('/^628\d{7,12}$/D', $phone) ? $phone : '';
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
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 40,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = curl_exec($curl);
        $result = ['body' => $body === false ? '' : $body, 'error' => curl_error($curl), 'http' => (int)curl_getinfo($curl, CURLINFO_HTTP_CODE)];
        curl_close($curl);
        return $result;
    }

    private function writeNotifyLog($orderid, array $response, $message)
    {
        log_place_order($this->code . '_notifyurl', $orderid . '----处理结果', $message);
        try { logApiAddNotify($orderid, 1, $response, $message); } catch (\Exception $exception) {}
    }
}
