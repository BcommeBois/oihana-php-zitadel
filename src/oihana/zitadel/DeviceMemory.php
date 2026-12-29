<?php

namespace oihana\zitadel;

/**
 * What remembers the devices each user signed in from.
 *
 * {@see \oihana\zitadel\traits\SessionCreatorTrait} asks it, when it creates a session, whether that session comes from a device
 * the user had never used. Which part of the `User-Agent` makes a device, and how long it is remembered, is up to the one that
 * implements it.
 *
 * @package oihana\zitadel
 * @author  Marc Alcaraz
 */
interface DeviceMemory
{
    /**
     * Remembers that a user uses a device, and tells whether it is new for that user.
     *
     * 🔑 Several requests of the same sign-in may ask at the same time : each of them has to receive the same answer, since only
     * one creates the session.
     *
     * @param string      $userKey   The key of the user.
     * @param string|null $userAgent The `User-Agent` of the request, or null when it sent none.
     *
     * @return bool|null Whether the user had never used this device ; false for the first device of a user. Null when it cannot
     *                   be told.
     */
    public function remember( string $userKey , ?string $userAgent ) :?bool ;
}
