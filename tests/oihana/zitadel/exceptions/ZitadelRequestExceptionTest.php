<?php

namespace tests\oihana\zitadel\exceptions;

use RuntimeException;

use oihana\zitadel\enums\ZitadelError;
use oihana\zitadel\exceptions\ZitadelRequestException;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests the {@see ZitadelRequestException} : what it carries and the message it writes.
 */
#[CoversClass( ZitadelRequestException::class )]
final class ZitadelRequestExceptionTest extends TestCase
{
    /**
     * The exception carries the request, the error tag and the status, and names them in its message.
     */
    public function testCarriesTheRefusedRequest() :void
    {
        $previous  = new RuntimeException( 'fictional cause' ) ;
        $exception = new ZitadelRequestException( 'POST' , '/management/v1/x/_search' , ZitadelError::HTTP_ERROR , 403 , $previous ) ;

        $this->assertInstanceOf( RuntimeException::class , $exception ) ;
        $this->assertSame( 'POST' , $exception->method ) ;
        $this->assertSame( '/management/v1/x/_search' , $exception->path ) ;
        $this->assertSame( ZitadelError::HTTP_ERROR , $exception->error ) ;
        $this->assertSame( 403 , $exception->status ) ;
        $this->assertSame( 403 , $exception->getCode() ) ;
        $this->assertSame( $previous , $exception->getPrevious() ) ;
        $this->assertSame( 'Zitadel refused POST /management/v1/x/_search : http_error (403).' , $exception->getMessage() ) ;
    }

    /**
     * Without an error tag nor a status, the message says an unknown error and no answer.
     */
    public function testDefaultsToAnUnknownErrorWithoutAnswer() :void
    {
        $exception = new ZitadelRequestException( 'GET' , '/v2/x' ) ;

        $this->assertNull( $exception->error ) ;
        $this->assertSame( 0 , $exception->status ) ;
        $this->assertSame( 'Zitadel refused GET /v2/x : ' . ZitadelError::UNKNOWN_ERROR . ' (0).' , $exception->getMessage() ) ;
    }
}
