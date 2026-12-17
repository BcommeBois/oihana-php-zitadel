<?php

namespace tests\oihana\zitadel\traits\client;

use oihana\zitadel\enums\ZitadelError;
use oihana\zitadel\enums\ZitadelOutput;
use oihana\zitadel\exceptions\ZitadelRequestException;
use oihana\zitadel\schema\constants\Zitadel;
use oihana\zitadel\traits\client\ZitadelClientTrait;
use oihana\zitadel\ZitadelClient;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Exception\ConnectException;

use Psr\Log\LoggerInterface;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests the base {@see ZitadelClientTrait} HTTP layer — the token-refresh
 * (JWT Bearer grant) and the structured request/requestRaw plumbing.
 *
 * These methods instantiate Guzzle internally, so the trait exposes a
 * single overridable {@see ZitadelClientTrait::createHttpClient()} factory
 * as a testability seam : the harness below overrides it to return a
 * Guzzle client backed by a `MockHandler`, letting every branch (success,
 * 4xx/5xx HTTP error, transport failure, missing token, body present/empty,
 * custom timeout) be exercised without a live Zitadel instance. A Guzzle
 * history middleware captures the outgoing requests so the wire contract
 * (token endpoint, Authorization header, JSON body) can be asserted.
 */
#[CoversTrait( ZitadelClientTrait::class )]
class ZitadelClientTraitTest extends TestCase
{
    /** @var array<string,mixed> Service account used to sign the JWT assertion. */
    private array $serviceAccount ;

    /** @var array<int,array{request:Request,response:mixed}> Guzzle request/response history. */
    private array $history = [] ;

    protected function setUp() :void
    {
        // A real RSA key is required: refreshToken() signs the JWT bearer
        // assertion with RS256, which needs a valid PEM private key.
        $res = openssl_pkey_new([ 'private_key_bits' => 2048 , 'private_key_type' => OPENSSL_KEYTYPE_RSA ]) ;
        openssl_pkey_export( $res , $pem ) ;

        $this->serviceAccount =
        [
            'userId' => 'svc-user' ,
            'keyId'  => 'kid-1' ,
            'key'    => $pem ,
        ] ;
    }

    /**
     * Builds a ZitadelClient subclass whose createHttpClient() returns a
     * Guzzle client driven by the supplied MockHandler queue, recording
     * each createHttpClient() config in `$harness->configs`.
     *
     * @param array<int,mixed>     $queue  MockHandler queue (Response / Exception).
     * @param LoggerInterface|null $logger Optional PSR logger to observe error logging.
     */
    private function harness( array $queue , ?LoggerInterface $logger = null ) :ZitadelClient
    {
        $this->history = [] ;

        $stack = HandlerStack::create( new MockHandler( $queue ) ) ;
        $stack->push( Middleware::history( $this->history ) ) ;
        $guzzle = new Client([ 'handler' => $stack ]) ;

        $harness = new class( 'https://issuer.example' , 'project-1' , $this->serviceAccount , $logger ) extends ZitadelClient
        {
            /** @var array<int,array<string,mixed>> */
            public array $configs = [] ;
            public ?Client $stub = null ;

            protected function createHttpClient( array $config ) :Client
            {
                $this->configs[] = $config ;
                return $this->stub ;
            }

            public function exposeResolveEndpoint( string $endpoint , array $params = [] ) :string
            {
                return $this->resolveEndpoint( $endpoint , $params ) ;
            }

            public function exposeRequest( string $method , string $path , array|object|null $body = null , ?int $timeout = null ) :?object
            {
                return $this->request( $method , $path , $body , $timeout ) ;
            }

            public function exposeRequestAllPages( string $method , string $path , int $limit = self::LIST_PAGE_LIMIT ) :array
            {
                return $this->requestAllPages( $method , $path , $limit ) ;
            }

            public function exposeRequestPage( string $method , string $path , int $limit , int $offset ) :array
            {
                return $this->requestPage( $method , $path , $limit , $offset ) ;
            }

            public function exposeRequestRaw( string $method , string $path , array|object|null $body = null , ?int $timeout = null , array $headers = [] ) :array
            {
                return $this->requestRaw( $method , $path , $body , $timeout , $headers ) ;
            }
        } ;

        $harness->stub = $guzzle ;

        return $harness ;
    }

    private function tokenResponse( array $payload = [ 'access_token' => 'tok-abc' , 'expires_in' => 3600 ] ) :Response
    {
        return new Response( 200 , [] , json_encode( $payload ) ) ;
    }

    // =========================================================================
    // resolveEndpoint()
    // =========================================================================

    public function testResolveEndpointReplacesASinglePlaceholder() :void
    {
        $client = $this->harness( [] ) ;

        $this->assertSame
        (
            '/management/v1/users/u-1' ,
            $client->exposeResolveEndpoint( '/management/v1/users/{userId}' , [ 'userId' => 'u-1' ] )
        ) ;
    }

    public function testResolveEndpointReplacesMultiplePlaceholders() :void
    {
        $client = $this->harness( [] ) ;

        $this->assertSame
        (
            '/management/v1/projects/p-1/roles/admin' ,
            $client->exposeResolveEndpoint
            (
                '/management/v1/projects/{projectId}/roles/{roleKey}' ,
                [ 'projectId' => 'p-1' , 'roleKey' => 'admin' ]
            )
        ) ;
    }

    public function testResolveEndpointReturnsTemplateUnchangedWithoutParams() :void
    {
        $client = $this->harness( [] ) ;

        $this->assertSame( '/v2/sessions/search' , $client->exposeResolveEndpoint( '/v2/sessions/search' ) ) ;
    }

    public function testResolveEndpointLeavesUnmatchedPlaceholdersIntact() :void
    {
        $client = $this->harness( [] ) ;

        $this->assertSame
        (
            '/x/u-1/{roleKey}' ,
            $client->exposeResolveEndpoint( '/x/{userId}/{roleKey}' , [ 'userId' => 'u-1' ] )
        ) ;
    }

    // =========================================================================
    // getAccessToken() / refreshToken()
    // =========================================================================

    public function testGetAccessTokenFetchesATokenFromTheTokenEndpoint() :void
    {
        $client = $this->harness( [ $this->tokenResponse() ] ) ;

        $this->assertSame( 'tok-abc' , $client->getAccessToken() ) ;

        // The token call hit the OAuth2 token endpoint with the JWT Bearer
        // grant assertion in the form body.
        $request = $this->history[ 0 ][ 'request' ] ;
        $this->assertSame( 'POST' , $request->getMethod() ) ;
        $this->assertSame( 'https://issuer.example/oauth/v2/token' , (string) $request->getUri() ) ;

        $form = (string) $request->getBody() ;
        $this->assertStringContainsString( 'grant_type=' , $form ) ;
        $this->assertStringContainsString( 'assertion=' , $form ) ;
    }

    public function testGetAccessTokenCachesTheTokenAcrossCalls() :void
    {
        $client = $this->harness( [ $this->tokenResponse() ] ) ;

        $first  = $client->getAccessToken() ;
        $second = $client->getAccessToken() ;

        $this->assertSame( 'tok-abc' , $first ) ;
        $this->assertSame( $first , $second ) ;
        // Cached: no second HTTP client built, no second token request.
        $this->assertCount( 1 , $client->configs , 'token must be fetched at most once while still valid' ) ;
        $this->assertCount( 1 , $this->history ) ;
    }

    public function testRefreshTokenDefaultsExpiryWhenExpiresInIsMissing() :void
    {
        // No expires_in → the 3600s default kicks in; the token is still
        // returned and cached (a missing expiry must not break the flow).
        $client = $this->harness( [ $this->tokenResponse( [ 'access_token' => 'tok-noexp' ] ) ] ) ;

        $this->assertSame( 'tok-noexp' , $client->getAccessToken() ) ;
        $this->assertSame( 'tok-noexp' , $client->getAccessToken() , 'token cached despite missing expires_in' ) ;
        $this->assertCount( 1 , $this->history ) ;
    }

    public function testRefreshTokenReturnsNullWhenResponseHasNoAccessToken() :void
    {
        $client = $this->harness( [ $this->tokenResponse( [ 'token_type' => 'Bearer' ] ) ] ) ;

        $this->assertNull( $client->getAccessToken() ) ;
    }

    public function testRefreshTokenReturnsNullAndLogsOnTransportFailure() :void
    {
        $logger = $this->createMock( LoggerInterface::class ) ;
        $logger->expects( $this->atLeastOnce() )->method( 'error' ) ;

        $client = $this->harness( [ new ConnectException( 'refused' , new Request( 'POST' , 'token' ) ) ] , $logger ) ;

        $this->assertNull( $client->getAccessToken() ) ;
    }

    // =========================================================================
    // requestRaw() — success branches
    // =========================================================================

    public function testRequestRawSuccessDecodesTheJsonBody() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{"id":"x"}' ) ] ) ;

        $result = $client->exposeRequestRaw( 'GET' , '/v2/x' ) ;

        $this->assertTrue( $result[ ZitadelOutput::SUCCESS ] ) ;
        $this->assertSame( 200 , $result[ ZitadelOutput::STATUS ] ) ;
        $this->assertSame( 'x' , $result[ ZitadelOutput::BODY ]->id ?? null ) ;
        $this->assertSame( '{"id":"x"}' , $result[ ZitadelOutput::RAW_BODY ] ) ;
        $this->assertNull( $result[ ZitadelOutput::ERROR ] ) ;
    }

    public function testRequestRawSuccessWithEmptyBodyYieldsNullBody() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 204 , [] , '' ) ] ) ;

        $result = $client->exposeRequestRaw( 'DELETE' , '/v2/x' ) ;

        $this->assertTrue( $result[ ZitadelOutput::SUCCESS ] ) ;
        $this->assertSame( 204 , $result[ ZitadelOutput::STATUS ] ) ;
        $this->assertNull( $result[ ZitadelOutput::BODY ] ) ;
        $this->assertSame( '' , $result[ ZitadelOutput::RAW_BODY ] ) ;
    }

    public function testRequestRawSendsBearerAuthAndJsonBodyWhenBodyProvided() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{}' ) ] ) ;

        $client->exposeRequestRaw( 'POST' , '/v2/x' , [ 'a' => 1 ] ) ;

        // history[0] is the token call; history[1] is the API call.
        $request = $this->history[ 1 ][ 'request' ] ;
        $this->assertSame( 'POST' , $request->getMethod() ) ;
        // base_uri is forwarded through the client config (asserted in the
        // timeout test); the request carries the resolved path.
        $this->assertSame( '/v2/x' , (string) $request->getUri() ) ;
        $this->assertSame( 'Bearer tok-abc' , $request->getHeaderLine( 'Authorization' ) ) ;
        $this->assertStringContainsString( 'application/json' , $request->getHeaderLine( 'Content-Type' ) ) ;
        $this->assertSame( [ 'a' => 1 ] , json_decode( (string) $request->getBody() , true ) ) ;
    }

    public function testRequestRawSendsTheExtraHeadersAfterItsOwn() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{}' ) ] ) ;

        $client->exposeRequestRaw( 'POST' , '/v2/x' , [ 'a' => 1 ] , null , [ 'Connect-Protocol-Version' => '1' ] ) ;

        $request = $this->history[ 1 ][ 'request' ] ;
        $this->assertSame( '1' , $request->getHeaderLine( 'Connect-Protocol-Version' ) ) ;
        $this->assertSame( 'Bearer tok-abc' , $request->getHeaderLine( 'Authorization' ) ) ;
        $this->assertStringContainsString( 'application/json' , $request->getHeaderLine( 'Content-Type' ) ) ;
    }

    public function testRequestRawOmitsJsonBodyWhenNoBodyProvided() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{}' ) ] ) ;

        $client->exposeRequestRaw( 'GET' , '/v2/x' ) ;

        $request = $this->history[ 1 ][ 'request' ] ;
        $this->assertSame( '' , (string) $request->getBody() , 'GET with no body must not carry a JSON payload' ) ;
    }

    // =========================================================================
    // requestRaw() — timeout forwarding
    // =========================================================================

    public function testRequestRawForwardsACustomTimeoutToTheClientConfig() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{}' ) ] ) ;

        $client->exposeRequestRaw( 'GET' , '/v2/x' , null , 5 ) ;

        // configs[0] = token client ; configs[1] = API client.
        $this->assertSame( 'https://issuer.example' , $client->configs[ 1 ][ 'base_uri' ] ) ;
        $this->assertSame( 5 , $client->configs[ 1 ][ 'timeout' ] ) ;
    }

    public function testRequestRawUsesTheDefaultTimeoutWhenNoneProvided() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{}' ) ] ) ;

        $client->exposeRequestRaw( 'GET' , '/v2/x' ) ;

        $this->assertSame( ZitadelClient::DEFAULT_TIMEOUT_SECONDS , $client->configs[ 1 ][ 'timeout' ] ) ;
    }

    // =========================================================================
    // requestRaw() — failure branches
    // =========================================================================

    public function testRequestRawReturnsNoTokenFailureWhenTokenUnavailable() :void
    {
        // The token call fails → getAccessToken() returns null → requestRaw
        // must short-circuit with a NO_TOKEN failure and never attempt the
        // API call.
        $client = $this->harness( [ new ConnectException( 'refused' , new Request( 'POST' , 'token' ) ) ] ) ;

        $result = $client->exposeRequestRaw( 'GET' , '/v2/x' ) ;

        $this->assertFalse( $result[ ZitadelOutput::SUCCESS ] ) ;
        $this->assertSame( 0 , $result[ ZitadelOutput::STATUS ] ) ;
        $this->assertSame( ZitadelError::NO_TOKEN , $result[ ZitadelOutput::ERROR ] ) ;
    }

    public function testRequestRawMapsHttpErrorToHttpErrorFailureWithBody() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 403 , [] , '{"message":"denied"}' ) ] ) ;

        $result = $client->exposeRequestRaw( 'POST' , '/v2/x' , [ 'a' => 1 ] ) ;

        $this->assertFalse( $result[ ZitadelOutput::SUCCESS ] ) ;
        $this->assertSame( 403 , $result[ ZitadelOutput::STATUS ] ) ;
        $this->assertSame( ZitadelError::HTTP_ERROR , $result[ ZitadelOutput::ERROR ] ) ;
        $this->assertSame( 'denied' , $result[ ZitadelOutput::BODY ]->message ?? null ) ;
        $this->assertSame( '{"message":"denied"}' , $result[ ZitadelOutput::RAW_BODY ] ) ;
    }

    public function testRequestRawHttpErrorWithEmptyBodyYieldsNullBody() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 500 , [] , '' ) ] ) ;

        $result = $client->exposeRequestRaw( 'GET' , '/v2/x' ) ;

        $this->assertFalse( $result[ ZitadelOutput::SUCCESS ] ) ;
        $this->assertSame( 500 , $result[ ZitadelOutput::STATUS ] ) ;
        $this->assertSame( ZitadelError::HTTP_ERROR , $result[ ZitadelOutput::ERROR ] ) ;
        $this->assertNull( $result[ ZitadelOutput::BODY ] ) ;
        $this->assertSame( '' , $result[ ZitadelOutput::RAW_BODY ] ) ;
    }

    public function testRequestRawLogsTheHttpError() :void
    {
        $logger = $this->createMock( LoggerInterface::class ) ;
        $logger->expects( $this->atLeastOnce() )->method( 'error' ) ;

        $client = $this->harness( [ $this->tokenResponse() , new Response( 404 , [] , '{"message":"nope"}' ) ] , $logger ) ;

        $client->exposeRequestRaw( 'GET' , '/v2/x' ) ;
    }

    public function testRequestRawMapsTransportFailureToTransportError() :void
    {
        $client = $this->harness
        (
            [ $this->tokenResponse() , new ConnectException( 'reset' , new Request( 'GET' , '/v2/x' ) ) ]
        ) ;

        $result = $client->exposeRequestRaw( 'GET' , '/v2/x' ) ;

        $this->assertFalse( $result[ ZitadelOutput::SUCCESS ] ) ;
        $this->assertSame( 0 , $result[ ZitadelOutput::STATUS ] ) ;
        $this->assertSame( ZitadelError::TRANSPORT_ERROR , $result[ ZitadelOutput::ERROR ] ) ;
    }

    // =========================================================================
    // request() — collapsed variant
    // =========================================================================

    public function testRequestReturnsTheDecodedBodyOnSuccess() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{"ok":true}' ) ] ) ;

        $body = $client->exposeRequest( 'GET' , '/v2/x' ) ;

        $this->assertSame( true , $body->ok ?? null ) ;
    }

    public function testRequestReturnsNullOnFailure() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 404 , [] , '{"message":"nope"}' ) ] ) ;

        $this->assertNull( $client->exposeRequest( 'GET' , '/v2/x' ) ) ;
    }

    // =========================================================================
    // requestPage() / requestAllPages() — the lists
    // =========================================================================

    /**
     * A page asks for its offset — sent as a string — and its limit, and returns the results.
     */
    public function testRequestPageSendsTheQueryAndReturnsTheResults() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{"result":[{"id":"r1"},{"id":"r2"}]}' ) ] ) ;

        $results = $client->exposeRequestPage( 'POST' , '/management/v1/x/_search' , 50 , 100 ) ;

        $this->assertSame( [ 'r1' , 'r2' ] , array_column( $results , 'id' ) ) ;

        $sent = json_decode( (string) $this->history[ 1 ][ 'request' ]->getBody() , true ) ;
        $this->assertSame( [ Zitadel::QUERY => [ Zitadel::OFFSET => '100' , Zitadel::LIMIT => 50 ] ] , $sent ) ;
    }

    /**
     * Zitadel leaves `result` out of an empty list : the page is empty.
     */
    public function testRequestPageWithoutResultIsAnEmptyPage() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{"details":{"totalResult":"0"}}' ) ] ) ;

        $this->assertSame( [] , $client->exposeRequestPage( 'POST' , '/management/v1/x/_search' , 100 , 0 ) ) ;
    }

    /**
     * A `result` that is not a list is an empty page.
     */
    public function testRequestPageWithAResultThatIsNotAListIsAnEmptyPage() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{"result":"unexpected"}' ) ] ) ;

        $this->assertSame( [] , $client->exposeRequestPage( 'POST' , '/management/v1/x/_search' , 100 , 0 ) ) ;
    }

    /**
     * A page Zitadel refuses throws, with the request, the error tag and the status : it is never an empty page.
     */
    public function testRequestPageThrowsWhenZitadelRefuses() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 403 , [] , '{"message":"forbidden"}' ) ] ) ;

        try
        {
            $client->exposeRequestPage( 'POST' , '/management/v1/x/_search' , 100 , 0 ) ;
            $this->fail( 'A refused page must throw.' ) ;
        }
        catch( ZitadelRequestException $e )
        {
            $this->assertSame( 'POST' , $e->method ) ;
            $this->assertSame( '/management/v1/x/_search' , $e->path ) ;
            $this->assertSame( ZitadelError::HTTP_ERROR , $e->error ) ;
            $this->assertSame( 403 , $e->status ) ;
        }
    }

    /**
     * The pages are read until a short one, and their results joined in order.
     */
    public function testRequestAllPagesReadsUntilAShortPage() :void
    {
        $client = $this->harness
        ([
            $this->tokenResponse() ,
            new Response( 200 , [] , '{"result":[{"id":"r1"},{"id":"r2"}]}' ) ,
            new Response( 200 , [] , '{"result":[{"id":"r3"}]}' ) ,
        ]) ;

        $results = $client->exposeRequestAllPages( 'POST' , '/management/v1/x/_search' , 2 ) ;

        $this->assertSame( [ 'r1' , 'r2' , 'r3' ] , array_column( $results , 'id' ) ) ;
        $this->assertCount( 3 , $this->history ) ;

        $offsets = array_map( fn( array $entry ) => json_decode( (string) $entry[ 'request' ]->getBody() , true )[ Zitadel::QUERY ][ Zitadel::OFFSET ] , array_slice( $this->history , 1 ) ) ;
        $this->assertSame( [ '0' , '2' ] , $offsets ) ;
    }

    /**
     * A full last page asks for one more, which comes back empty.
     */
    public function testRequestAllPagesAsksOneMorePageAfterAFullOne() :void
    {
        $client = $this->harness
        ([
            $this->tokenResponse() ,
            new Response( 200 , [] , '{"result":[{"id":"r1"},{"id":"r2"}]}' ) ,
            new Response( 200 , [] , '{"details":{}}' ) ,
        ]) ;

        $this->assertSame( [ 'r1' , 'r2' ] , array_column( $client->exposeRequestAllPages( 'POST' , '/management/v1/x/_search' , 2 ) , 'id' ) ) ;
    }

    /**
     * A limit below one asks for one result per page.
     */
    public function testRequestAllPagesClampsTheLimitToOne() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{}' ) ] ) ;

        $client->exposeRequestAllPages( 'POST' , '/management/v1/x/_search' , 0 ) ;

        $sent = json_decode( (string) $this->history[ 1 ][ 'request' ]->getBody() , true ) ;
        $this->assertSame( 1 , $sent[ Zitadel::QUERY ][ Zitadel::LIMIT ] ) ;
    }

    /**
     * The default limit is {@see ZitadelClient::LIST_PAGE_LIMIT}.
     */
    public function testRequestAllPagesAsksTheDefaultLimit() :void
    {
        $client = $this->harness( [ $this->tokenResponse() , new Response( 200 , [] , '{}' ) ] ) ;

        $client->exposeRequestAllPages( 'POST' , '/management/v1/x/_search' ) ;

        $sent = json_decode( (string) $this->history[ 1 ][ 'request' ]->getBody() , true ) ;
        $this->assertSame( ZitadelClient::LIST_PAGE_LIMIT , $sent[ Zitadel::QUERY ][ Zitadel::LIMIT ] ) ;
    }

    /**
     * A refused page after a read one throws : the first page is never returned as the whole list.
     */
    public function testRequestAllPagesThrowsWhenALaterPageIsRefused() :void
    {
        $client = $this->harness
        ([
            $this->tokenResponse() ,
            new Response( 200 , [] , '{"result":[{"id":"r1"},{"id":"r2"}]}' ) ,
            new Response( 503 , [] , '' ) ,
        ]) ;

        $this->expectException( ZitadelRequestException::class ) ;

        $client->exposeRequestAllPages( 'POST' , '/management/v1/x/_search' , 2 ) ;
    }

    // =========================================================================
    // createHttpClient() — the production factory body (the seam itself)
    // =========================================================================

    public function testCreateHttpClientBuildsARealGuzzleClient() :void
    {
        // The harness overrides createHttpClient(), so its production body is
        // never run by the other tests. Exercise it directly on a real
        // client — instantiating Guzzle performs no I/O.
        $client = new ZitadelClient( 'https://issuer.example' , 'project-1' , $this->serviceAccount ) ;

        $method = new \ReflectionMethod( ZitadelClient::class , 'createHttpClient' ) ;
        $guzzle = $method->invoke( $client , [ 'base_uri' => 'https://issuer.example' , 'timeout' => 10 ] ) ;

        $this->assertInstanceOf( Client::class , $guzzle ) ;
    }
}
