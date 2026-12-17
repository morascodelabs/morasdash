<?php
/**
 * AWS Signature Version 4, used to sign requests to S3-compatible storage (AWS S3, Backblaze B2,
 * Wasabi, Cloudflare R2, MinIO and similar). Pure functions, so they can be tested directly.
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'MORASDASH_TESTING' ) ) {
	exit;
}

class MorasDash_SigV4 {

	/**
	 * Returns the Authorization header value.
	 *
	 * @param string $method     HTTP method.
	 * @param string $path       Encoded URI path, starting with "/".
	 * @param string $query      Canonical query string ("" when none).
	 * @param array  $headers    Lower-case header name => value. Must include host and x-amz-date.
	 * @param string $payload_hash Hex SHA-256 of the body.
	 * @param string $amz_date   Timestamp, YYYYMMDDTHHMMSSZ.
	 * @param string $region     Region, such as us-east-1.
	 * @param string $service    Service name, usually "s3".
	 * @param string $key_id     Access key ID.
	 * @param string $secret     Secret access key.
	 */
	public static function authorization( $method, $path, $query, array $headers, $payload_hash, $amz_date, $region, $service, $key_id, $secret ) {
		$headers['x-amz-content-sha256'] = $payload_hash;
		$headers['x-amz-date']           = $amz_date;
		ksort( $headers );

		$canon_headers = '';
		$signed        = array();
		foreach ( $headers as $name => $value ) {
			$name           = strtolower( $name );
			$canon_headers .= $name . ':' . trim( preg_replace( '/\s+/', ' ', (string) $value ) ) . "\n";
			$signed[]       = $name;
		}
		$signed_list = implode( ';', $signed );

		$canonical = implode(
			"\n",
			array(
				strtoupper( $method ),
				$path,
				$query,
				$canon_headers,
				$signed_list,
				$payload_hash,
			)
		);

		$date  = substr( $amz_date, 0, 8 );
		$scope = $date . '/' . $region . '/' . $service . '/aws4_request';
		$to    = "AWS4-HMAC-SHA256\n" . $amz_date . "\n" . $scope . "\n" . hash( 'sha256', $canonical );

		$k = hash_hmac( 'sha256', $date, 'AWS4' . $secret, true );
		$k = hash_hmac( 'sha256', $region, $k, true );
		$k = hash_hmac( 'sha256', $service, $k, true );
		$k = hash_hmac( 'sha256', 'aws4_request', $k, true );

		$sig = hash_hmac( 'sha256', $to, $k );
		return 'AWS4-HMAC-SHA256 Credential=' . $key_id . '/' . $scope . ', SignedHeaders=' . $signed_list . ', Signature=' . $sig;
	}

	/** Encodes an object key for a URI path, keeping "/" as the separator. */
	public static function encode_path( $key ) {
		return '/' . implode( '/', array_map( 'rawurlencode', explode( '/', ltrim( $key, '/' ) ) ) );
	}
}
