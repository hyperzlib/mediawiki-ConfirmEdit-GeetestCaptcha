<?php

use MediaWiki\Config\ServiceOptions;
use MediaWiki\MediaWikiServices;

return [
	'GeetestCaptcha.GeetestLib' => static function ( MediaWikiServices $services ): GeetestLib {
		return new GeetestLib(
			$services->getHttpRequestFactory(),
			new ServiceOptions(
				GeetestLib::CONSTRUCTOR_OPTIONS,
				$services->getMainConfig()
			)
		);
	},
];
