<?php
// 仅在服务端使用。也可通过同名环境变量覆盖测试配置。
return array(
    'base_url' => 'http://td.qnldy.cc',
    'client_id' => getenv('ORDER_CLIENT_ID') ?: '20001',
    'key' => getenv('ORDER_CLIENT_KEY') ?: 'client-demo-key-20001',
);
