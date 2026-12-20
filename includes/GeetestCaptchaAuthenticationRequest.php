<?php

use MediaWiki\Extension\ConfirmEdit\Auth\CaptchaAuthenticationRequest;

/**
 * Authentication request for GeetestCaptcha.
 */
class GeetestCaptchaAuthenticationRequest extends CaptchaAuthenticationRequest {
	public function __construct() {
		parent::__construct( null, [] );
	}

	public function loadFromSubmission( array $data ) {
		return true;
	}

	public function getFieldInfo() {
		$fieldInfo = parent::getFieldInfo();

		return [
			'captchaWord' => [
				'type' => 'string',
				'label' => $fieldInfo['captchaInfo']['label'],
				'help' => wfMessage( 'renocaptcha-help' ),
			],
		];
	}
}
