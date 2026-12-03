<?php
class ZohoAuthInfos {

	private $infos = array(
		'data_center'        => '',
		'zoho_client_id'     => '',
		'zoho_client_secret' => '',
		'zoho_user_email'    => '',
		'zoho_redirect_url'  => '',
		'zoho_api_base_url'  => '',
		'zoho_account_url'   => '',
		'zoho_authorized'    => '',
		'refresh_token'      => '',
		'access_token'       => '',
		'expires_in'    	 => '',
		'time'               => '',

	);

	function __construct() {
		$this->setAll();
		$this->infos['time'] = time(); // this field no need. only for make unique
	}

	public function setInfo( $key, $val ) {
		if ( array_key_exists( $key, $this->infos ) ) {
			$this->infos[ $key ] = $val;
		}
		return $this;
	}

	public function getInfo( $key ) {
		return $this->infos[ $key ] ?? '';
	}

	const SAVE_NONCE_ACTION  = 'w3s_cf7_zoho_save_auth';
	const OAUTH_NONCE_ACTION = 'w3s_cf7_zoho_oauth';

	/**
	 * Data center suffixes selectable on the settings page.
	 */
	public static function allowedDataCenters() {
		return array( '.com', '.eu', '.com.au', '.in' );
	}

	/**
	 * Only genuine Zoho accounts servers may receive the client secret / tokens.
	 */
	public static function isAllowedAccountUrl( $url ) {
		return is_string( $url )
			&& (bool) preg_match( '#^https://accounts\.(zoho\.(com|eu|in|com\.au|jp|com\.cn|uk|sa)|zohocloud\.ca)$#', $url );
	}

	/**
	 * Validates the OAuth "state" value returned by Zoho (CSRF protection for the callback).
	 */
	public static function isValidOAuthState( $get ) {
		return isset( $get['state'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $get['state'] ) ), self::OAUTH_NONCE_ACTION );
	}

	public function storeInfo( $data = null ) {

		if ( isset( $data['store_zoho_info'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You are not allowed to do this.', 'w3s-cf7-zoho' ) );
			}
			check_admin_referer( self::SAVE_NONCE_ACTION );

			$data        = wp_unslash( $data );
			$data_center = sanitize_text_field( $data['data_center'] ?? '' );
			if ( ! in_array( $data_center, self::allowedDataCenters(), true ) ) {
				$data_center = '';
			}

			$this->setInfo( 'data_center', $data_center );
			$this->setInfo( 'zoho_client_id', sanitize_text_field( $data['zoho_client_id'] ?? '' ) );
			$this->setInfo( 'zoho_client_secret', sanitize_text_field( $data['zoho_client_secret'] ?? '' ) );
			$this->setInfo( 'zoho_user_email', sanitize_email( $data['zoho_user_email'] ?? '' ) );
			$this->setInfo( 'zoho_redirect_url', sanitize_text_field(  admin_url('edit.php?post_type=w3s_cf7&page=w3s-cf7-zoho') ) );
			$store = update_option( '_zoho_auth_infos', serialize( $this->infos ) );
			$this->message( $store );

		} else {
			$this->setAll();
			update_option( '_zoho_auth_infos', serialize( $this->infos ) );
		}
	}


	private function setAll() {
		$infos = get_option( '_zoho_auth_infos' );
		// $this->infos = array_merge($this->infos,unserialize($infos));
		$infos = is_string( $infos ) ? unserialize( $infos, array( 'allowed_classes' => false ) ) : $infos;
		if ( is_array( $infos ) ) {
			foreach ( $infos as $k => $v ) {
				if ( array_key_exists( $k, $this->infos ) && ! $this->infos[ $k ] ) {
					$this->infos[ $k ] = $v;
				}
			}
		}
	}

	public function message( $true ) {
		$message = '';
		$class   = '';

		if ( $true ) {
			$message = 'Settings saved.';
			$class   = 'notice-success';
		} else {
			$message = 'Something Wrong';
			$class   = 'notice-error';
		}
		$notice  = '';
		$notice .= "<div class='notice is-dismissible $class'>";
		$notice .= "<p><strong>$message</strong></p>";
		$notice .= "<button type='button' class='notice-dismiss' onClick=\"this.closest('.notice').outerHTML='' \"></button>";
		$notice .= '</div>';

		add_action(
			'_message_',
			function() use ( $notice ) {
				echo $notice;
			}
		);

	}



	public function refreshToken($get)
    {
		if(isset($get['code'])){
			if ( ! current_user_can( 'manage_options' ) || ! self::isValidOAuthState( $get ) || ! self::isAllowedAccountUrl( $this->infos['zoho_account_url'] ) ) {
				$this->message( false );
				return;
			}

			$postInput = [
				'client_id' => $this->infos['zoho_client_id'],
				'client_secret' => $this->infos['zoho_client_secret'],
				'code' => sanitize_text_field( wp_unslash( $get['code'] ) ),
				'redirect_uri' => $this->infos['zoho_redirect_url'],
				'grant_type' => 'authorization_code',
			];
			$url = $this->infos['zoho_account_url'].'/oauth/v2/token';
			$ch = curl_init($url);
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postInput));
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			$response = curl_exec($ch);
			$statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			$responseBody = json_decode($response, true);
			if (isset($responseBody['refresh_token']) && isset($responseBody['access_token'])) {
				$expires_in = time()+$responseBody['expires_in']-60;
				$this->setInfo( 'refresh_token', sanitize_text_field($responseBody['refresh_token']));
				$this->setInfo( 'access_token', sanitize_text_field($responseBody['access_token']));
				$this->setInfo( 'expires_in', sanitize_text_field($expires_in));
				$store = update_option( '_zoho_auth_infos', serialize( $this->infos ) );
				$this->message(true);

			} else {
				$this->message(false);
			}
		}
       
    }
	public function getAccess()
    {
	
		if(time() > $this->infos['expires_in']  ){
			// Never send the client secret / refresh token anywhere but Zoho.
			if ( ! self::isAllowedAccountUrl( $this->infos['zoho_account_url'] ) ) {
				return $this->infos;
			}

			$postInput = [
				'client_id' => $this->infos['zoho_client_id'],
				'client_secret' => $this->infos['zoho_client_secret'],
				'refresh_token' => $this->infos['refresh_token'],
				'grant_type' => 'refresh_token',
			];
			$url = $this->infos['zoho_account_url'].'/oauth/v2/token';
			$ch = curl_init($url);
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postInput));
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			$response = curl_exec($ch);
			$statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			$responseBody = json_decode($response, true);
			if (isset($responseBody['access_token'])) {
				$expires_in = time()+$responseBody['expires_in']-60;
				$this->setInfo( 'access_token', sanitize_text_field($responseBody['access_token']));
				$this->setInfo( 'expires_in', sanitize_text_field($expires_in));
				$store = update_option( '_zoho_auth_infos', serialize( $this->infos ) );

				return $this->infos;
			} 
		}
		return $this->infos;
       
    }
	public function zohoFields($module)
    {

		$setting = $this->getAccess();
		$url = $setting['zoho_api_base_url'] . '/crm/v5/settings/fields?module='.$module;
        $headers = [
            'Authorization: Zoho-oauthtoken '.$setting['access_token'],
            'Content-Type: application/json',
        ];
		$curl = curl_init();

		curl_setopt_array($curl, array(
		  CURLOPT_URL => $url,
		  CURLOPT_RETURNTRANSFER => true,
		  CURLOPT_ENCODING => '',
		  CURLOPT_MAXREDIRS => 10,
		  CURLOPT_TIMEOUT => 0,
		  CURLOPT_FOLLOWLOCATION => true,
		  CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
		  CURLOPT_CUSTOMREQUEST => 'GET',
		  CURLOPT_HTTPHEADER => $headers,
		));
		
		$response = curl_exec($curl);
		
		curl_close($curl);
		$responseBody = json_decode($response, true);
		return isset($responseBody['fields']) ? $responseBody['fields'] : [];

       
    }
	public function zohoUpsert($module, $fields)
    {

		$setting = $this->getAccess();
		$url = $setting['zoho_api_base_url'] . '/crm/v5/'.$module.'/upsert';
        $headers = [
            'Authorization: Zoho-oauthtoken '.$setting['access_token'],
            'Content-Type: application/json',
        ];

		$curl = curl_init();
		curl_setopt_array($curl, array(
		  CURLOPT_URL => $url,
		  CURLOPT_RETURNTRANSFER => true,
		  CURLOPT_ENCODING => '',
		  CURLOPT_MAXREDIRS => 10,
		  CURLOPT_TIMEOUT => 0,
		  CURLOPT_FOLLOWLOCATION => true,
		  CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
		  CURLOPT_CUSTOMREQUEST => 'POST',
		  CURLOPT_POSTFIELDS =>json_encode(["data" => [$fields]]),
		  CURLOPT_HTTPHEADER => $headers,
		));
		$response = curl_exec($curl);
		$statusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
		curl_close($curl);
		$responseBody = json_decode($response, true);

		// Return full response data including status and message
		$result = array(
			'status_code' => $statusCode,
			'response_body' => $responseBody,
			'raw_response' => $response,
		);

		if(isset($responseBody['data'][0]['status'])){
			$result['status'] = $responseBody['data'][0]['status'];
			$result['message'] = $responseBody['data'][0]['message'];
			$result['details'] = isset($responseBody['data'][0]['details']) ? $responseBody['data'][0]['details'] : array();
		}else{
			if(isset($responseBody['message'])){
				$result['status'] = 'error';
				$result['message'] = $responseBody['message'];
			}else{
				$result['status'] = 'error';
				$result['message'] = 'something wrong';
			}
		}
		
		return $result;
       
    }


}