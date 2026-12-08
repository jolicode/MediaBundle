<?php

namespace JoliCode\MediaBundle\Tests\Transformation;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Processor\ProcessorInterface;
use JoliCode\MediaBundle\Transformation\Transformation;

class StubProcessor implements ProcessorInterface
{
    /**
     * @param Format[]|null $outputFormats null for every format
     */
    public function __construct(
        private readonly Binary $result,
        private readonly ?\Throwable $failure = null,
        private readonly ?array $outputFormats = null,
    ) {
    }

    public function canProcessInputFormat(string $inputFormat): bool
    {
        return true;
    }

    public function canProcessOutputFormat(string $inputFormat): bool
    {
        return \in_array(Format::fromName($inputFormat), $this->getProcessableOutputFormats(), true);
    }

    public function getName(): string
    {
        return 'stub';
    }

    public function getProcessableInputFormats(): array
    {
        return Format::cases();
    }

    public function getProcessableOutputFormats(): array
    {
        return $this->outputFormats ?? Format::cases();
    }

    public function process(Binary $binary, Transformation $transformation, array $processingOptions = [], ?string $forceOutputFormat = null): Binary
    {
        if ($this->failure instanceof \Throwable) {
            throw $this->failure;
        }

        return $this->result;
    }
}
