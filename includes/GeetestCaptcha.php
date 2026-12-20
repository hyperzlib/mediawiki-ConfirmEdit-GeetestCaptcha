<?php

use MediaWiki\Api\ApiBase;
use MediaWiki\Auth\AuthenticationRequest;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\ConfirmEdit\Auth\CaptchaAuthenticationRequest;
use MediaWiki\Extension\ConfirmEdit\Hooks as ConfirmEditHooks;
use MediaWiki\Extension\ConfirmEdit\SimpleCaptcha\SimpleCaptcha;
use MediaWiki\Html\Html;
use MediaWiki\Language\RawMessage;
use MediaWiki\MediaWikiServices;
use MediaWiki\Request\WebRequest;
use MediaWiki\Status\Status;
use MediaWiki\User\User;

class GeetestCaptcha extends SimpleCaptcha {
	/** @var string */
	protected static $messagePrefix = 'geetest-';

	/** @var string[] */
	private array $passedId = [];

	private ?string $error = null;

	public function getCode() {
		$requestContext = RequestContext::getMain();
		$user = $requestContext->getUser();
		$request = $requestContext->getRequest();
		if ($user->isAnon) {
			$uid = 'guest';
		} else {
			$uid = (string)$user->getId();
		}

		$geetestLib = $this->getGeetestLib();
		$data = [
			'user_id' => $uid,
			'client_type' => 'web',
			'ip_address' => $request->getIP(),
		];
		$code = $geetestLib->preProcess( $data, 1 );
		$session = [
			'gtserver' => $code['success'],
			'user_id' => $uid,
		];
		$sessId = $this->storeCaptcha( $session );
		$code['id'] = $sessId;
		return $code;
	}

	private function getGeetestLib(): GeetestLib {
		return MediaWikiServices::getInstance()->getService( 'GeetestCaptcha.GeetestLib' );
	}

	private function buildGeetestWidget( string $scene = 'normal' ): string {
		$jsParam = json_encode( $scene );
		return Html::openElement( 'script', [
			'type' => 'text/javascript',
		] ) . 'if(typeof mw !== "undefined") {
			mw.loader.using(["ext.confirmEdit.GeetestCaptcha.styles", "ext.confirmEdit.GeetestCaptcha"], function(){
				isekai.initConfirmEditGeetest(' . $jsParam . ');
			});
		}' . Html::closeElement( 'script' ) . Html::openElement( 'div', [
			'class' => [
				'geetest-captcha',
				'mw-confirmedit-captcha-fail' => (bool)$this->error,
			],
		] ) . '<div class="loading">
			<div class="bounce1"></div>
			<div class="bounce2"></div>
			<div class="bounce3"></div>
		</div>';
	}

	/**
	 * Get the captcha form.
	 * @param int $tabIndex
	 * @return array
	 */
	public function getFormInformation( $tabIndex = 1 ) {
		$output = $this->buildGeetestWidget() . Html::hidden( 'wpCaptchaId', '', [
			'class' => 'geetest-captcha-id',
		] ) . Html::hidden( 'wpCaptchaWord', '', [
			'class' => 'geetest-captcha-data',
		] ) . Html::closeElement( 'div' );
		return [
			'html' => $output,
			'modules' => [
				'ext.confirmEdit.GeetestCaptcha.styles',
				'ext.confirmEdit.GeetestCaptcha',
				'ext.confirmEdit.GeetestCaptcha.init',
			],
		];
	}

	/**
	 * @param Status|array|string $info
	 */
	protected function logCheckError( $info ) {
		if ( $info instanceof Status ) {
			$errors = $info->getErrors();
			$error = $errors[0][0] ?? 'unknown';
		} elseif ( is_array( $info ) ) {
			$error = implode( ',', $info );
		} else {
			$error = $info;
		}

		wfDebugLog( 'captcha', 'Unable to validate response: ' . $error );
	}

	/**
	 * @param WebRequest $request
	 * @return array
	 */
	protected function getCaptchaParamsFromRequest( WebRequest $request ) {
		$index = $request->getVal( 'wpCaptchaId', $request->getVal( 'captchaid' ) );
		$response = json_decode( $request->getVal( 'wpCaptchaWord',
			$request->getVal( 'captchaword' ) ), true );

		return [ $index, $response ];
	}

	/**
	 * Check if the user solved the captcha.
	 *
	 * @param mixed $index
	 * @param mixed $request Captcha response data
	 * @return bool
	 */
	protected function passCaptcha( $index, $request ) {
		$requestContext = RequestContext::getMain();
		$user = $requestContext->getUser();
		$webRequest = $requestContext->getRequest();

		if ( !$request || !is_array( $request ) ) {
			[ $index, $request ] = $this->getCaptchaParamsFromRequest( $webRequest );
		}
		if ( isset( $request['geetest_id'] ) ) {
			$index = $request['geetest_id'];
		}
		if ( !isset(
			$request['geetest_challenge'],
			$request['geetest_validate'],
			$request['geetest_seccode']
		) ) {
			return false;
		}
		if ( in_array( $index, $this->passedId, true ) ) {
			return true;
		}

		$uid = (string)$user->getId();
		$session = $this->retrieveCaptcha( $index );
		$this->clearCaptcha( $index );
		if ( !$session ) {
			return false;
		}

		$geetestLib = $this->getGeetestLib();
		$data = [
			'user_id' => $uid,
			'client_type' => 'web',
			'ip_address' => $webRequest->getIP(),
		];

		if ( (int)( $session['gtserver'] ?? 0 ) === 1 ) {
			$status = $geetestLib->successValidate(
				$request['geetest_challenge'],
				$request['geetest_validate'],
				$request['geetest_seccode'],
				$data
			);
		} else {
			$status = $geetestLib->failValidate(
				$request['geetest_challenge'],
				$request['geetest_validate'],
				$request['geetest_seccode']
			);
		}

		if ( $status ) {
			$this->passedId[] = $index;
			return true;
		}
		return false;
	}

	public function passCaptchaLimited( $index, $request, User $user ) {
		return $this->passCaptcha( $index, $request );
	}

	/**
	 * @param array &$resultArr
	 */
	protected function addCaptchaAPI( &$resultArr ) {
		$resultArr['captcha'] = $this->describeCaptchaType();
		$resultArr['captcha']['error'] = $this->error;
		$resultArr['captcha']['id'] = bin2hex( random_bytes( 16 ) );
		$resultArr['captcha']['question'] = $this->buildGeetestWidget( 'mobileFrontend' );
	}

	/**
	 * @return array
	 */
	public function describeCaptchaType() {
		return [
			'type' => 'geetestcaptcha',
			'mime' => 'text/html',
			'key' => $this->getGeetestLib()->getCaptchaId(),
		];
	}

	/**
	 * Show a message asking the user to enter a captcha on edit
	 * The result will be treated as wiki text
	 *
	 * @param string $action Action being performed
	 * @return string Wikitext
	 */
	public function getMessage( $action ) {
		$msg = parent::getMessage( $action );
		if ( $this->error ) {
			$msg = new RawMessage( '<div class="error">$1</div>', [ $msg ] );
		}
		return $msg;
	}

	/**
	 * @param ApiBase &$module
	 * @param array &$params
	 * @param int $flags
	 * @return bool
	 */
	public function apiGetAllowedParams( ApiBase $module, &$params, $flags ) {
		if ( $this->isAPICaptchaModule( $module ) ) {
			$params['captchaword'] = [
				ApiBase::PARAM_HELP_MSG => 'captcha-apihelp-param-captchaword',
			];
			$params['captchaid'] = [
				ApiBase::PARAM_HELP_MSG => 'captcha-apihelp-param-captchaid',
			];
		}

		return true;
	}

	public function getError() {
		return $this->error;
	}

	public function getCaptcha() {
	    return [];
	}

	/**
	 * @param array $captchaData
	 * @param string $id
	 * @return \MediaWiki\Message\Message
	 */
	public function getCaptchaInfo( $captchaData, $id ) {
		return wfMessage( 'renocaptcha-info' );
	}

	/**
	 * @return GeetestCaptchaAuthenticationRequest
	 */
	public function createAuthenticationRequest() {
		return new GeetestCaptchaAuthenticationRequest();
	}

	/**
	 * @param array $requests
	 * @param array $fieldInfo
	 * @param array &$formDescriptor
	 * @param string $action
	 */
	public function onAuthChangeFormFields(
		array $requests, array $fieldInfo, array &$formDescriptor, $action
	) {
		$req = AuthenticationRequest::getRequestByClass( $requests,
			CaptchaAuthenticationRequest::class, true );
		if ( !$req ) {
			return;
		}

		// ugly way to retrieve error information
		$captcha = ConfirmEditHooks::getInstance();

		$formDescriptor['captchaWord'] = [
			'class' => HTMLGeetestCaptchaField::class,
			'error' => $captcha->getError(),
		] + $formDescriptor['captchaWord'];
	}
}
