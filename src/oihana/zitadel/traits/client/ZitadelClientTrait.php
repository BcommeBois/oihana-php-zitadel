<?php

namespace oihana\zitadel\traits\client;

use Throwable;

use Firebase\JWT\JWT;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\GuzzleException;

use oihana\enums\http\AuthScheme;
use oihana\enums\http\GuzzleOption;
use oihana\enums\http\HttpHeader;
use oihana\enums\oauth2\OAuth2GrantType;
use oihana\enums\oauth2\OAuth2Parameter;
use oihana\enums\oauth2\OAuth2TokenField;
use oihana\files\enums\FileMimeType;
use oihana\zitadel\enums\ZitadelError;
use oihana\zitadel\enums\ZitadelOutput;
use oihana\zitadel\exceptions\ZitadelRequestException;
use oihana\zitadel\schema\constants\Zitadel;

use xyz\oihana\schema\auth\Keyfile;
use xyz\oihana\schema\constants\JWTAlgorithm;
use xyz\oihana\schema\constants\JwtClaim;

use oihana\zitadel\enums\ZitadelEndpoint;
use oihana\zitadel\enums\ZitadelScope;

use Psr\Log\LoggerInterface;

/**
 * Client for the Zitadel Management API (v1).
 *
 * Uses a service account (JWT Bearer grant) to authenticate and manage
 * users, roles, and projects in Zitadel.
 *
 * @package oihana\zitadel
 * @author  Marc Alcaraz
 */
trait ZitadelClientTrait
{
    /**
     * Creates a new ZitadelClient instance.
     *
     * @param string               $issuer         The Zitadel issuer URL.
     * @param string               $projectId      The Zitadel project ID.
     * @param array                $serviceAccount The service account data (from zitadel-sa.json).
     * @param LoggerInterface|null $logger         Optional PSR logger.
     */
    public function __construct
    (
        protected string           $issuer ,
        protected string           $projectId ,
        protected array            $serviceAccount ,
        protected ?LoggerInterface $logger = null
    ) {}

    /**
     * Default per-request timeout (seconds) for calls issued through
     * {@see request()} and {@see requestRaw()}.
     *
     * Callers can override this per call with the optional `$timeout`
     * parameter — used for example by
     * {@see ZitadelClientSessionTrait::revokeSession()} to bound the
     * worst-case latency of bulk session revocation propagation.
     */
    public const int DEFAULT_TIMEOUT_SECONDS = 10 ;

    /**
     * The results asked per page when a list is read page after page
     * through {@see requestAllPages()}.
     */
    public const int LIST_PAGE_LIMIT = 100 ;

    /**
     * Cached management access token.
     */
    private ?string $accessToken = null ;

    /**
     * Token expiration timestamp.
     */
    private int $tokenExpires = 0 ;

    /**
     * Returns a valid management access token.
     */
    public function getAccessToken() :?string
    {
        if( $this->accessToken && time() < $this->tokenExpires )
        {
            return $this->accessToken ;
        }
        return $this->refreshToken() ;
    }

    /**
     * Obtains a fresh management access token using JWT Bearer grant.
     */
    protected function refreshToken() :?string
    {
        try
        {
            $now       = time() ;
            $assertion = JWT::encode
            (
                [
                    JwtClaim::ISSUER     => $this->serviceAccount[ Keyfile::USER_ID ] ,
                    JwtClaim::SUBJECT    => $this->serviceAccount[ Keyfile::USER_ID ] ,
                    JwtClaim::AUDIENCE   => $this->issuer ,
                    JwtClaim::ISSUED_AT  => $now ,
                    JwtClaim::EXPIRES_AT => $now + 3600 ,
                ] ,
                $this->serviceAccount[ Keyfile::KEY ] ,
                JWTAlgorithm::RS256 ,
                $this->serviceAccount[ Keyfile::KEY_ID ]
            ) ;

            $client   = $this->createHttpClient([ GuzzleOption::TIMEOUT => self::DEFAULT_TIMEOUT_SECONDS ]) ;
            $response = $client->post( $this->issuer . ZitadelEndpoint::TOKEN ,
            [
                GuzzleOption::FORM_PARAMS =>
                [
                    OAuth2Parameter::GRANT_TYPE => OAuth2GrantType::JWT_BEARER ,
                    OAuth2Parameter::SCOPE      => ZitadelScope::OPENID . ' ' . ZitadelScope::ZITADEL_MANAGEMENT ,
                    OAuth2Parameter::ASSERTION  => $assertion ,
                ]
            ]) ;

            $data = json_decode( $response->getBody()->getContents() , true ) ;

            $this->accessToken  = $data[ OAuth2TokenField::ACCESS_TOKEN ] ?? null ;
            $this->tokenExpires = $now + ( $data[ OAuth2TokenField::EXPIRES_IN ] ?? 3600 ) - 60 ;

            return $this->accessToken ;
        }
        catch( Throwable $e )
        {
            $this->logger?->error( "ZitadelClient: token refresh failed: {$e->getMessage()}" ) ;
            return null ;
        }
    }

    /**
     * Resolves an endpoint template by replacing placeholders.
     *
     * @param string $endpoint The endpoint template (e.g., '/management/v1/users/{userId}').
     * @param array  $params   The parameters to replace (e.g., ['userId' => '123']).
     *
     * @return string The resolved endpoint.
     */
    protected function resolveEndpoint( string $endpoint , array $params = [] ) :string
    {
        foreach( $params as $key => $value )
        {
            $endpoint = str_replace( '{' . $key . '}' , $value , $endpoint ) ;
        }

        return $endpoint ;
    }

    /**
     * Makes an authenticated request to the Zitadel Management API.
     *
     * Convenience wrapper around {@see requestRaw()} that flattens the
     * structured response: returns the decoded body on success, `null`
     * on any failure (HTTP error, transport error, missing token).
     *
     * Use this when you do not need to differentiate between failure modes
     * (e.g. fire-and-forget calls). When you need to map specific HTTP
     * status codes to your own error response (e.g. 401 invalid_code →
     * 410 Gone, 5xx → 502 Bad Gateway), use {@see requestRaw()} instead.
     *
     * @param string                 $method  HTTP verb.
     * @param string                 $path    Resolved endpoint path.
     * @param array|object|null      $body    Optional JSON body.
     * @param int|null               $timeout Optional per-call timeout in seconds, overrides {@see DEFAULT_TIMEOUT_SECONDS}.
     */
    protected function request( string $method , string $path , array|object|null $body = null , ?int $timeout = null ) :?object
    {
        $result = $this->requestRaw( $method , $path , $body , $timeout ) ;
        return $result[ ZitadelOutput::SUCCESS ] ? $result[ ZitadelOutput::BODY ] : null ;
    }

    /**
     * Reads a `_search` endpoint page after page and returns every result.
     *
     * Each page asks for `$limit` results from the current offset ; the
     * reading stops at the first page shorter than `$limit`.
     *
     * @param string $method HTTP verb.
     * @param string $path   Resolved endpoint path.
     * @param int    $limit  The results asked per page.
     *
     * @return array<int, mixed> The results of every page, in order.
     *
     * @throws ZitadelRequestException When Zitadel refuses one of the pages.
     */
    protected function requestAllPages( string $method , string $path , int $limit = self::LIST_PAGE_LIMIT ) :array
    {
        $limit   = max( 1 , $limit ) ;
        $results = [] ;
        $offset  = 0 ;

        do
        {
            $page    = $this->requestPage( $method , $path , $limit , $offset ) ;
            $results = [ ...$results , ...$page ] ;
            $offset += $limit ;
        }
        while( count( $page ) === $limit ) ;

        return $results ;
    }

    /**
     * Reads one page of a `_search` endpoint.
     *
     * A refused request throws : it is never read as an empty page. An
     * answer without a `result` list — Zitadel leaves the key out of an
     * empty one — is an empty page.
     *
     * @param string $method HTTP verb.
     * @param string $path   Resolved endpoint path.
     * @param int    $limit  The results asked.
     * @param int    $offset The results skipped.
     *
     * @return array<int, mixed> The results of the page.
     *
     * @throws ZitadelRequestException When Zitadel refuses the request.
     */
    protected function requestPage( string $method , string $path , int $limit , int $offset ) :array
    {
        $output = $this->requestRaw
        (
            $method ,
            $path ,
            [
                Zitadel::QUERY =>
                [
                    Zitadel::OFFSET => (string) $offset ,
                    Zitadel::LIMIT  => $limit ,
                ] ,
            ]
        ) ;

        if( !$output[ ZitadelOutput::SUCCESS ] )
        {
            throw new ZitadelRequestException( $method , $path , $output[ ZitadelOutput::ERROR ] , $output[ ZitadelOutput::STATUS ] ) ;
        }

        $results = $output[ ZitadelOutput::BODY ]->result ?? [] ;

        return is_array( $results ) ? $results : [] ;
    }

    /**
     * Makes an authenticated request and returns a structured result.
     *
     * Unlike {@see request()}, this method never collapses errors to `null`.
     * It always returns an associative array describing the outcome so the
     * caller can map specific HTTP status codes (or transport failures) to
     * its own error contract.
     *
     * The returned shape is:
     *
     * ```
     * [
     *     'success'   => bool,        // true iff a 2xx response was received
     *     'status'    => int,         // HTTP status (0 if no response — auth/transport failure)
     *     'body'      => mixed|null,  // decoded JSON body when present, else null
     *     'rawBody'   => string,      // raw response body, useful for diagnostics
     *     'error'     => string|null, // null on success, short error tag otherwise
     *                                 // ('no_token' | 'http_error' | 'transport_error')
     * ]
     * ```
     *
     * Logging behaviour matches {@see request()} (errors are still logged
     * via the PSR-3 logger). The caller decides how to surface the failure
     * to its own consumers.
     *
     * @param string                 $method  HTTP verb.
     * @param string                 $path    Resolved endpoint path.
     * @param array|object|null      $body    Optional JSON body.
     * @param int|null               $timeout Optional per-call timeout in seconds, overrides {@see DEFAULT_TIMEOUT_SECONDS}.
     * @param array<string,string>   $headers Optional headers, sent after the authorization and the content type ;
     *                                        a Connect call passes its protocol version here.
     */
    protected function requestRaw( string $method , string $path , array|object|null $body = null , ?int $timeout = null , array $headers = [] ) :array
    {
        $token = $this->getAccessToken() ;

        if( !$token )
        {
            $this->logger?->error( 'ZitadelClient: no access token available' ) ;
            return ZitadelOutput::failure( ZitadelError::NO_TOKEN ) ;
        }

        try
        {
            $client = $this->createHttpClient([ GuzzleOption::BASE_URI => $this->issuer , GuzzleOption::TIMEOUT => $timeout ?? self::DEFAULT_TIMEOUT_SECONDS ]) ;

            $options =
            [
                GuzzleOption::HEADERS =>
                [
                    HttpHeader::AUTHORIZATION => AuthScheme::prefix( AuthScheme::BEARER ) . $token ,
                    HttpHeader::CONTENT_TYPE  => FileMimeType::JSON ,
                    ...$headers ,
                ]
            ] ;

            if( $body !== null )
            {
                $options[ GuzzleOption::JSON ] = $body ;
            }

            $response = $client->request( $method , $path , $options ) ;
            $rawBody  = $response->getBody()->getContents() ;

            return ZitadelOutput::success
            (
                $response->getStatusCode() ,
                $rawBody !== '' ? json_decode( $rawBody ) : null ,
                $rawBody ,
            ) ;
        }
        catch( BadResponseException $e )
        {
            $status  = $e->getResponse()?->getStatusCode() ?? 0 ;
            $rawBody = (string) ( $e->getResponse()?->getBody() ?? '' ) ;

            $this->logger?->error
            (
                "ZitadelClient: $method $path → HTTP $status — "
                . $e->getMessage()
                . ( $rawBody !== '' ? " — response body: $rawBody" : '' )
            ) ;

            return ZitadelOutput::failure
            (
                ZitadelError::HTTP_ERROR ,
                $status ,
                $rawBody !== '' ? json_decode( $rawBody ) : null ,
                $rawBody ,
            ) ;
        }
        catch( GuzzleException $e )
        {
            $this->logger?->error( "ZitadelClient: $method $path failed (transport): {$e->getMessage()}" ) ;
            return ZitadelOutput::failure( ZitadelError::TRANSPORT_ERROR ) ;
        }
    }

    /**
     * Creates the underlying Guzzle HTTP client used to reach Zitadel.
     *
     * Isolated in a single overridable factory so the transport layer can
     * be substituted : production returns a real {@see Client}, while tests
     * override this method to inject a Guzzle handler stack backed by a
     * `MockHandler`. This is the seam that lets {@see refreshToken()} and
     * {@see requestRaw()} be exercised end-to-end without a live Zitadel
     * instance. Behaviour in production is unchanged — the method simply
     * wraps `new Client( $config )`.
     *
     * @param array<string,mixed> $config Guzzle client configuration
     *                                    (base URI, timeout, …).
     *
     * @return Client A configured Guzzle client.
     */
    protected function createHttpClient( array $config ) :Client
    {
        return new Client( $config ) ;
    }
}
