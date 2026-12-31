<?php

namespace JoliCode\MediaBundle\Exception;

/**
 * The rasterizer cannot run, whatever the media: a missing binary, a full disk... The media is submitted again on the next attempt.
 */
class RasterizerUnavailableException extends RasterizationFailedException
{
}
