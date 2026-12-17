<?php

namespace oihana\zitadel\enums;

/**
 * Defines the Connect protocol values the Zitadel v2 services ask for.
 *
 * The v2 services that have no REST path (such as the internal
 * permission service) are reached with a Connect unary call : a `POST`
 * of a JSON body to `/<package>.<Service>/<Method>`, which carries the
 * protocol version header.
 *
 * @package oihana\zitadel\enums
 * @author  Marc Alcaraz
 */
class ZitadelConnect
{
    /**
     * The header that names the version of the Connect protocol.
     */
    public const string PROTOCOL_VERSION_HEADER = 'Connect-Protocol-Version' ;

    /**
     * The version of the Connect protocol sent with a call.
     */
    public const string PROTOCOL_VERSION = '1' ;
}
