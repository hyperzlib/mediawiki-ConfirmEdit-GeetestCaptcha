<?php

use MediaWiki\Config\ServiceOptions;
use MediaWiki\Http\HttpRequestFactory;

class GeetestLib {
	private const SDK_VERSION = 'php_3.0.0';

	/**
	 * @internal For use by ServiceWiring
	 */
	public const CONSTRUCTOR_OPTIONS = [
		'GeetestID',
		'GeetestKey',
		'GeetestConnectTimeout',
		'GeetestSocketTimeout',
	];

	private string $captchaId;
	private string $privateKey;
	private HttpRequestFactory $httpRequestFactory;
	private int $connectTimeout;
	private int $socketTimeout;

	public function __construct( HttpRequestFactory $httpRequestFactory, ServiceOptions $options ) {
		$options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
		$this->httpRequestFactory = $httpRequestFactory;
		$this->captchaId = (string)$options->get( 'GeetestID' );
		$this->privateKey = (string)$options->get( 'GeetestKey' );
		$this->connectTimeout = max( 1, (int)$options->get( 'GeetestConnectTimeout' ) );
		$this->socketTimeout = max( 1, (int)$options->get( 'GeetestSocketTimeout' ) );
	}

	public function getCaptchaId(): string {
		return $this->captchaId;
	}

	/**
	 * Initialize a captcha.
	 *
	 * @param array $param
	 * @param int $newCaptcha
	 * @return array
	 */
	public function preProcess( array $param, int $newCaptcha = 1 ): array {
		$data = array_merge( [
			'gt' => $this->captchaId,
			'new_captcha' => $newCaptcha,
		], $param );
		$url = 'https://api.geetest.com/register.php?' . http_build_query( $data );
		$challenge = $this->sendGetRequest( $url );
		if ( strlen( $challenge ) !== 32 ) {
			return $this->failbackProcess();
		}
		return $this->successProcess( $challenge );
	}

	private function successProcess( string $challenge ): array {
		return [
			'success' => 1,
			'gt' => $this->captchaId,
			'challenge' => md5( $challenge . $this->privateKey ),
			'new_captcha' => 1,
		];
	}

	private function failbackProcess(): array {
		$rnd1 = md5( (string)random_int( 0, 100 ) );
		$rnd2 = md5( (string)random_int( 0, 100 ) );
		return [
			'success' => 0,
			'gt' => $this->captchaId,
			'challenge' => $rnd1 . substr( $rnd2, 0, 2 ),
			'new_captcha' => 1,
		];
	}

	/**
	 * Validate the captcha response using the Geetest server.
	 *
	 * @param string $challenge
	 * @param string $validate
	 * @param string $seccode
	 * @param array $param
	 * @param int $jsonFormat
	 * @return bool
	 */
	public function successValidate(
		string $challenge,
		string $validate,
		string $seccode,
		array $param,
		int $jsonFormat = 1
	): bool {
		if ( !$this->checkValidate( $challenge, $validate ) ) {
			return false;
		}
		$query = array_merge( [
			'seccode' => $seccode,
			'timestamp' => time(),
			'challenge' => $challenge,
			'captchaid' => $this->captchaId,
			'json_format' => $jsonFormat,
			'sdk' => self::SDK_VERSION,
		], $param );
		$response = $this->postRequest( 'https://api.geetest.com/validate.php', $query );
		$obj = json_decode( $response, true );
		if ( !is_array( $obj ) || !isset( $obj['seccode'] ) ) {
			return false;
		}
		return hash_equals( md5( $seccode ), (string)$obj['seccode'] );
	}

	/**
	 * Validate the captcha response locally in failback mode.
	 *
	 * @param string $challenge
	 * @param string $validate
	 * @param string $seccode
	 * @return bool
	 */
	public function failValidate( string $challenge, string $validate, string $seccode ): bool {
		return hash_equals( md5( $challenge ), $validate );
	}

	private function checkValidate( string $challenge, string $validate ): bool {
		if ( strlen( $validate ) !== 32 ) {
			return false;
		}
		return hash_equals( md5( $this->privateKey . 'geetest' . $challenge ), $validate );
	}

	private function sendGetRequest( string $url ): string {
		return $this->httpRequestFactory->request( 'GET', $url, [
			'timeout' => $this->socketTimeout,
			'connectTimeout' => $this->connectTimeout,
		], __METHOD__ ) ?? '';
	}

	private function postRequest( string $url, array $postData ): string {
		if ( !$postData ) {
			return '';
		}
		return $this->httpRequestFactory->request( 'POST', $url, [
			'postData' => $postData,
			'timeout' => $this->socketTimeout,
			'connectTimeout' => $this->connectTimeout,
		], __METHOD__ ) ?? '';
	}
}
