<?php return array(
    'root' => array(
        'name' => 'advanced-ads/advanced-ads-amp',
        'pretty_version' => '1.13.0',
        'version' => '1.13.0.0',
        'reference' => null,
        'type' => 'wordpress-plugin',
        'install_path' => __DIR__ . '/../../',
        'aliases' => array(),
        'dev' => false,
    ),
    'versions' => array(
        'advanced-ads/advanced-ads-amp' => array(
            'pretty_version' => '1.13.0',
            'version' => '1.13.0.0',
            'reference' => null,
            'type' => 'wordpress-plugin',
            'install_path' => __DIR__ . '/../../',
            'aliases' => array(),
            'dev_requirement' => false,
        ),
        'advanced-ads/updater' => array(
            'pretty_version' => 'dev-main',
            'version' => 'dev-main',
            'reference' => '98bf27b3c1a151b1d94e4a633d8add00b2030527',
            'type' => 'library',
            'install_path' => __DIR__ . '/../advanced-ads/updater',
            'aliases' => array(
                0 => '9999999-dev',
            ),
            'dev_requirement' => false,
        ),
    ),
);
