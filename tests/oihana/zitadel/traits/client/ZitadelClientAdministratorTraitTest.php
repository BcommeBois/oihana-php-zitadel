<?php

namespace tests\oihana\zitadel\traits\client;

use oihana\zitadel\enums\ZitadelEndpoint;
use oihana\zitadel\enums\ZitadelError;
use oihana\zitadel\enums\ZitadelOutput;
use oihana\zitadel\exceptions\ZitadelRequestException;
use oihana\zitadel\schema\constants\Zitadel;
use oihana\zitadel\traits\client\ZitadelClientAdministratorTrait;
use oihana\zitadel\ZitadelClient;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests the {@see ZitadelClientAdministratorTrait} contract against the
 * Zitadel v2 internal permission service.
 */
#[CoversTrait( ZitadelClientAdministratorTrait::class )]
#[AllowMockObjectsWithoutExpectations]
class ZitadelClientAdministratorTraitTest extends TestCase
{
    private const string USER_ID = '100001' ;

    /**
     * Builds a ZitadelClient whose protected requestRaw() answers the
     * supplied output, and captures the arguments of the call.
     *
     * @param array<string,mixed> $output   The output requestRaw() returns.
     * @param array<string,mixed> $captured The arguments of the call.
     */
    private function createClient( array $output , array &$captured ) :ZitadelClient
    {
        $client = $this->getMockBuilder( ZitadelClient::class )
            ->setConstructorArgs([ 'https://issuer.example' , 'project-1' , [] ])
            ->onlyMethods([ 'requestRaw' ])
            ->getMock() ;

        $client
            ->method( 'requestRaw' )
            ->willReturnCallback
            (
                function( string $method , string $path , array|object|null $body = null , ?int $timeout = null , array $headers = [] ) use ( &$captured , $output ) :array
                {
                    $captured = [ 'method' => $method , 'path' => $path , 'body' => $body , 'timeout' => $timeout , 'headers' => $headers ] ;
                    return $output ;
                }
            ) ;

        return $client ;
    }

    /**
     * Asserts that counting throws a ZitadelRequestException carrying the error and the status.
     */
    private function assertCountThrows( array $output , ?string $error , int $status ) :void
    {
        $captured = [] ;
        $client   = $this->createClient( $output , $captured ) ;

        try
        {
            $client->countAdministratorRoles( self::USER_ID ) ;
            $this->fail( 'countAdministratorRoles() must throw' ) ;
        }
        catch( ZitadelRequestException $e )
        {
            $this->assertSame( 'POST'                          , $e->method ) ;
            $this->assertSame( ZitadelEndpoint::ADMINISTRATORS , $e->path   ) ;
            $this->assertSame( $error                          , $e->error  ) ;
            $this->assertSame( $status                         , $e->status ) ;
        }
    }

    // =========================================================================
    // The call
    // =========================================================================

    public function testItAsksTheAdministratorsOfTheUserWithTheConnectHeader() :void
    {
        $captured = [] ;
        $client   = $this->createClient( ZitadelOutput::success( 200 , (object) [] ) , $captured ) ;

        $client->countAdministratorRoles( self::USER_ID ) ;

        $this->assertSame( 'POST' , $captured[ 'method' ] ) ;
        $this->assertSame( '/zitadel.internal_permission.v2.InternalPermissionService/ListAdministrators' , $captured[ 'path' ] ) ;
        $this->assertSame
        (
            [
                Zitadel::FILTERS    => [ [ Zitadel::IN_USER_IDS_FILTER => [ Zitadel::IDS => [ self::USER_ID ] ] ] ] ,
                Zitadel::PAGINATION => [ Zitadel::LIMIT => 1 ] ,
            ] ,
            $captured[ 'body' ]
        ) ;
        $this->assertNull( $captured[ 'timeout' ] ) ;
        $this->assertSame( [ 'Connect-Protocol-Version' => '1' ] , $captured[ 'headers' ] ) ;
    }

    // =========================================================================
    // The count
    // =========================================================================

    public function testItReadsTheTotalZitadelWritesAsAString() :void
    {
        $captured = [] ;
        $client   = $this->createClient( ZitadelOutput::success( 200 , (object)
        [
            'pagination'     => (object) [ 'totalResult' => '2' , 'appliedLimit' => '1' ] ,
            'administrators' => [ (object) [ 'roles' => [ 'ORG_OWNER' ] ] ] ,
        ]) , $captured ) ;

        $this->assertSame( 2 , $client->countAdministratorRoles( self::USER_ID ) ) ;
    }

    public function testItReadsATotalWrittenAsANumber() :void
    {
        $captured = [] ;
        $client   = $this->createClient( ZitadelOutput::success( 200 , (object) [ 'pagination' => (object) [ 'totalResult' => 3 ] ] ) , $captured ) ;

        $this->assertSame( 3 , $client->countAdministratorRoles( self::USER_ID ) ) ;
    }

    public function testItCountsTheRolesTheServiceAccountCannotSee() :void
    {
        $captured = [] ;
        $client   = $this->createClient( ZitadelOutput::success( 200 , (object)
        [
            'pagination' => (object) [ 'totalResult' => '1' , 'appliedLimit' => '1' ] ,
        ]) , $captured ) ;

        $this->assertSame( 1 , $client->countAdministratorRoles( self::USER_ID ) ) ;
    }

    public function testAnAnswerWithoutTotalNorAdministratorsCountsNoRole() :void
    {
        $captured = [] ;
        $client   = $this->createClient( ZitadelOutput::success( 200 , (object) [ 'pagination' => (object) [ 'appliedLimit' => '1' ] ] ) , $captured ) ;

        $this->assertSame( 0 , $client->countAdministratorRoles( self::USER_ID ) ) ;
    }

    public function testAnEmptyAnswerCountsNoRole() :void
    {
        $captured = [] ;
        $client   = $this->createClient( ZitadelOutput::success( 200 , (object) [] ) , $captured ) ;

        $this->assertSame( 0 , $client->countAdministratorRoles( self::USER_ID ) ) ;
    }

    // =========================================================================
    // Never a zero it cannot read
    // =========================================================================

    public function testARefusedCallThrows() :void
    {
        $this->assertCountThrows( ZitadelOutput::failure( ZitadelError::HTTP_ERROR , 403 ) , ZitadelError::HTTP_ERROR , 403 ) ;
    }

    public function testAnAnswerThatIsNotAnObjectThrows() :void
    {
        $this->assertCountThrows( ZitadelOutput::success( 200 , null ) , ZitadelError::INVALID_RESPONSE , 200 ) ;
    }

    public function testATotalThatIsNotAWholeNumberThrows() :void
    {
        $this->assertCountThrows( ZitadelOutput::success( 200 , (object) [ 'pagination' => (object) [ 'totalResult' => 'two' ] ] ) , ZitadelError::INVALID_RESPONSE , 200 ) ;
    }

    public function testANegativeTotalThrows() :void
    {
        $this->assertCountThrows( ZitadelOutput::success( 200 , (object) [ 'pagination' => (object) [ 'totalResult' => -1 ] ] ) , ZitadelError::INVALID_RESPONSE , 200 ) ;
    }

    public function testAdministratorsWithoutATotalThrow() :void
    {
        $this->assertCountThrows( ZitadelOutput::success( 200 , (object) [ 'administrators' => [ (object) [ 'roles' => [ 'ORG_OWNER' ] ] ] ] ) , ZitadelError::INVALID_RESPONSE , 200 ) ;
    }
}
