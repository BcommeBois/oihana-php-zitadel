<?php

namespace oihana\zitadel\traits\client;

use oihana\enums\http\HttpMethod;

use oihana\zitadel\enums\ZitadelConnect;
use oihana\zitadel\enums\ZitadelEndpoint;
use oihana\zitadel\enums\ZitadelError;
use oihana\zitadel\enums\ZitadelOutput;
use oihana\zitadel\exceptions\ZitadelRequestException;
use oihana\zitadel\schema\constants\Zitadel;

/**
 * Zitadel administrators surface (v2 internal permission service).
 *
 * - {@see self::countAdministratorRoles()} — `POST /zitadel.internal_permission.v2.InternalPermissionService/ListAdministrators`
 *
 * An administrator role is a membership of the instance, of an
 * organization, of a project or of a project grant (`IAM_OWNER`,
 * `ORG_OWNER`, `PROJECT_OWNER`…). It is distinct from a project role
 * granted to a user.
 *
 * @package oihana\zitadel
 * @author  Marc Alcaraz
 */
trait ZitadelClientAdministratorTrait
{
    use ZitadelClientTrait ;

    /**
     * Counts the administrator roles of a user, the hidden ones included.
     *
     * Zitadel lists only the roles the service account has the right to
     * read — an organization manager does not read the roles of the
     * instance —, but its `totalResult` counts them all. The count is
     * therefore what tells whether a user administers something, whatever
     * the service account can see.
     *
     * The answer follows the JSON mapping of protobuf, which leaves a zero
     * out : an answer without `totalResult` and without any administrator
     * counts no role. An answer that is not an object, a `totalResult`
     * that is not a whole number, or administrators without a
     * `totalResult`, cannot be read : it throws, it never counts zero.
     *
     * @param string $userId The Zitadel user id.
     *
     * @return int The number of administrator roles of the user.
     *
     * @throws ZitadelRequestException When Zitadel refuses the call, or when its answer cannot be read.
     */
    public function countAdministratorRoles( string $userId ) :int
    {
        $output = $this->requestRaw
        (
            HttpMethod::POST ,
            ZitadelEndpoint::ADMINISTRATORS ,
            [
                Zitadel::FILTERS    => [ [ Zitadel::IN_USER_IDS_FILTER => [ Zitadel::IDS => [ $userId ] ] ] ] ,
                Zitadel::PAGINATION => [ Zitadel::LIMIT => 1 ] ,
            ] ,
            null ,
            [ ZitadelConnect::PROTOCOL_VERSION_HEADER => ZitadelConnect::PROTOCOL_VERSION ]
        ) ;

        $status = $output[ ZitadelOutput::STATUS ] ;

        if( !$output[ ZitadelOutput::SUCCESS ] )
        {
            throw new ZitadelRequestException( HttpMethod::POST , ZitadelEndpoint::ADMINISTRATORS , $output[ ZitadelOutput::ERROR ] , $status ) ;
        }

        $body = $output[ ZitadelOutput::BODY ] ;

        if( !is_object( $body ) )
        {
            throw new ZitadelRequestException( HttpMethod::POST , ZitadelEndpoint::ADMINISTRATORS , ZitadelError::INVALID_RESPONSE , $status ) ;
        }

        $total          = $body->{ Zitadel::PAGINATION }->{ Zitadel::TOTAL_RESULT } ?? null ;
        $administrators = $body->{ Zitadel::ADMINISTRATORS } ?? [] ;

        if( $total === null && $administrators === [] )
        {
            return 0 ;
        }

        if( is_int( $total ) && $total >= 0 )
        {
            return $total ;
        }

        if( is_string( $total ) && ctype_digit( $total ) )
        {
            return (int) $total ;
        }

        throw new ZitadelRequestException( HttpMethod::POST , ZitadelEndpoint::ADMINISTRATORS , ZitadelError::INVALID_RESPONSE , $status ) ;
    }
}
