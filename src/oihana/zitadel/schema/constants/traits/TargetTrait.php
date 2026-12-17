<?php

namespace oihana\zitadel\schema\constants\traits;

/**
 * Constants for the properties of the Zitadel actions : targets and executions.
 */
trait TargetTrait
{
    public const string CONDITION    = 'condition' ;
    public const string ENDPOINT     = 'endpoint' ;
    public const string EVENT        = 'event' ;
    public const string PAYLOAD_TYPE = 'payloadType' ;
    public const string REST_WEBHOOK = 'restWebhook' ;
    public const string TARGETS      = 'targets' ;
    public const string TIMEOUT      = 'timeout' ;
}
