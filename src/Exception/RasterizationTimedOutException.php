<?php

namespace JoliCode\MediaBundle\Exception;

/**
 * The rasterization took too long: the media is not submitted again for an hour, until it changes.
 */
class RasterizationTimedOutException extends RasterizationFailedException
{
}
