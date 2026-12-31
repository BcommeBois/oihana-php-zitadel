<?php

namespace oihana\zitadel\exceptions;

use RuntimeException;
use Throwable;

use oihana\zitadel\enums\ZitadelError;

/**
 * Exception thrown when Zitadel refuses a request whose answer the caller
 * cannot replace by an empty value.
 *
 * The list methods of the client throw it — {@see \oihana\zitadel\traits\client\ZitadelClientUserTrait::listUsers()},
 * {@see \oihana\zitadel\traits\client\ZitadelClientServiceTrait::listUserKeys()},
 * {@see \oihana\zitadel\traits\client\ZitadelClientRoleTrait::listRoles()} and
 * {@see \oihana\zitadel\traits\client\ZitadelClientApplicationTrait::searchApplications()} — so a refused
 * listing is never read as an empty one : a cleanup that compares the
 * listing with its own records would otherwise see nothing to keep.
 *
 * The exception carries the error tag of {@see \oihana\zitadel\enums\ZitadelError}
 * and the HTTP status of the answer (`0` when no answer was received).
 *
 * @package oihana\zitadel\exceptions
 * @author  Marc Alcaraz
 *
 * @example
 * ```php
 * use oihana\zitadel\exceptions\ZitadelRequestException;
 *
 * try
 * {
 *     $roles = $client->listRoles() ;
 * }
 * catch( ZitadelRequestException $e )
 * {
 *     echo $e->getMessage() ; // Zitadel refused POST /management/v1/projects/…/roles/_search : http_error (403).
 * }
 * ```
 */
class ZitadelRequestException extends RuntimeException
{
    /**
     * Creates a new ZitadelRequestException instance.
     *
     * @param string         $method   The HTTP verb of the refused request.
     * @param string         $path     The resolved path of the refused request.
     * @param string|null    $error    The error tag, one of the {@see \oihana\zitadel\enums\ZitadelError} constants.
     * @param int            $status   The HTTP status of the answer, `0` when no answer was received.
     * @param Throwable|null $previous The previous throwable, if any.
     */
    public function __construct
    (
        public readonly string  $method ,
        public readonly string  $path ,
        public readonly ?string $error  = null ,
        public readonly int     $status = 0 ,
        ?Throwable              $previous = null
    )
    {
        parent::__construct
        (
            sprintf( 'Zitadel refused %s %s : %s (%d).' , $method , $path , $error ?? ZitadelError::UNKNOWN_ERROR , $status ) ,
            $status ,
            $previous
        ) ;
    }
}
