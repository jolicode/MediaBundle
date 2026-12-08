<?php

namespace JoliCode\MediaBundle\Conversion;

enum ConversionResult
{
    case Stored;
    case AlreadyStored;
    case NotProcessable;
}
