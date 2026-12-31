<?php

namespace JoliCode\MediaBundle\Transformation;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Exception\RasterizationFailedException;
use JoliCode\MediaBundle\Exception\RasterizerUnavailableException;
use JoliCode\MediaBundle\Exception\UnprocessableMediaException;
use JoliCode\MediaBundle\Inspector\TransformationDataHolder;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\MediaVariation;
use JoliCode\MediaBundle\PostProcessor\PostProcessorContainer;
use JoliCode\MediaBundle\Processor\ProcessorContainer;
use JoliCode\MediaBundle\Rasterizer\RasterizerInterface;
use JoliCode\MediaBundle\Transformer\NeedsImmediateProcessingTransformerInterface;
use Psr\Log\LoggerInterface;

readonly class TransformationProcessor
{
    public function __construct(
        private ProcessorContainer $processorContainer,
        private PostProcessorContainer $postProcessorContainer,
        private ?LoggerInterface $logger = null,
        private ?TransformationDataHolder $transformationDataHolder = null,
    ) {
    }

    /**
     * @return Format[]
     */
    public function getProcessableInputFormats(): array
    {
        return $this->processorContainer->getProcessableInputFormats();
    }

    public function process(Transformation $transformation): Binary
    {
        $this->transformationDataHolder?->create($transformation->getMediaVariation());

        return $this->runTransformers($transformation);
    }

    /**
     * Generates a variation from its media, rasterized first when no processor can read it.
     */
    public function processMediaVariation(MediaVariation $mediaVariation): Binary
    {
        $this->transformationDataHolder?->create($mediaVariation);

        try {
            $media = $mediaVariation->getMedia();
            $rasterizer = $this->processorContainer->getRasterizer($media->getFormat());

            if (!$rasterizer instanceof RasterizerInterface) {
                $binary = $media->getBinary();
            } else {
                $reused = $this->processorContainer->isRasterized($media);
                $binary = $this->rasterize($mediaVariation);
                $this->transformationDataHolder?->addRasterizerStep($mediaVariation, $rasterizer->getName(), $reused);
            }
        } catch (\Throwable $throwable) {
            $this->transformationDataHolder?->abort();

            throw $throwable;
        }

        return $this->runTransformers(new Transformation($binary, $mediaVariation));
    }

    private function rasterize(MediaVariation $mediaVariation): Binary
    {
        try {
            return $this->processorContainer->rasterize($mediaVariation->getMedia());
        } catch (RasterizationFailedException $rasterizationFailedException) {
            $this->logger?->error(\sprintf(
                'Could not apply the variation "%s" to the media "%s". %s',
                $mediaVariation->getVariation()->getName(),
                $mediaVariation->getMedia()->getPath(),
                $rasterizationFailedException->getMessage(),
            ), [
                'exception' => $rasterizationFailedException,
                'media' => $mediaVariation->getMedia()->getPath(),
                'variation' => $mediaVariation->getVariation()->getName(),
            ]);

            // a missing binary may be installed before the next attempt
            if ($rasterizationFailedException instanceof RasterizerUnavailableException) {
                throw $rasterizationFailedException;
            }

            throw UnprocessableMediaException::fromRasterizationFailure($mediaVariation, $rasterizationFailedException);
        }
    }

    private function runTransformers(Transformation $transformation): Binary
    {
        try {
            $this->runPreProcessors($transformation);

            if ($transformation->hasTransformers() && !$transformation->hasKnownDimensions()) {
                throw UnprocessableMediaException::fromTransformation($transformation, 'the pixel dimensions of the media could not be determined, hence its transformers cannot be applied');
            }

            while ($transformer = $transformation->shiftTransformers()) {
                if ($transformer instanceof NeedsImmediateProcessingTransformerInterface) {
                    $transformation->setBinary(
                        $this->runTransformation($transformation)
                    );

                    if (!$transformation->hasKnownDimensions()) {
                        throw UnprocessableMediaException::fromTransformation($transformation, \sprintf('the pixel dimensions of the intermediate binary produced before the "%s" transformer could not be determined', $transformer::class));
                    }
                }

                $transformer->transform($transformation);

                if ($transformer instanceof NeedsImmediateProcessingTransformerInterface) {
                    $this->transformationDataHolder?->addStep($transformation, \sprintf(
                        'Executed the "%s" transformer',
                        $transformer::class
                    ), [
                        'transformation' => $transformer->getAsMetadata(),
                    ]);
                }
            }

            $binary = $this->runTransformation($transformation);
            $binary = $this->runPostProcessors($transformation, $binary);
        } catch (\Throwable $throwable) {
            $this->transformationDataHolder?->abort();

            throw $throwable;
        }

        $this->transformationDataHolder?->complete($transformation->getMediaVariation(), $binary);

        return $binary;
    }

    private function runTransformation(Transformation $transformation): Binary
    {
        if (!$transformation->mustRun()) {
            return $transformation->getBinary();
        }

        $outputFormats = $transformation->getPossibleOutputFormats();
        $failures = [];

        foreach ($outputFormats as $outputFormat) {
            $processors = $this->processorContainer->getProcessors($transformation->getInputFormat(), $outputFormat, $transformation->getVariation());

            foreach ($processors as $processor) {
                $processorOptions = $transformation->getProcessorOptions($processor->getName());
                $statusDescription = '';

                try {
                    $binary = $processor->process(
                        $transformation->getBinary(),
                        $transformation,
                        $processorOptions,
                        $outputFormat,
                    );
                    $statusDescription = \sprintf(
                        'Executed the transformation with the "%s" processor',
                        $processor->getName()
                    );

                    return $binary;
                } catch (\Throwable $e) {
                    // continue with the next processor
                    $this->logger?->error(\sprintf(
                        'Could not apply the variation "%s" to the media "%s". The "%s" processor failed with the following error:%s',
                        $transformation->getVariationName(),
                        $transformation->getBinary()->getPath() ?? '-',
                        $processor::class,
                        "\n\n" . $e->getMessage(),
                    ), [
                        'exception' => $e,
                        'media' => $transformation->getBinary()->getPath() ?? '-',
                        'variation' => $transformation->getVariationName(),
                    ]);
                    $statusDescription = \sprintf(
                        'Failed to execute the transformation with the "%s" processor',
                        $processor->getName()
                    );
                    $failures[$processor->getName()] = $e->getMessage();
                } finally {
                    $this->transformationDataHolder?->addStep($transformation, $statusDescription, [
                        'transformation' => $transformation->getAsMetadata(),
                        'processorOptions' => $processorOptions,
                        'outputFormat' => $outputFormat,
                    ]);
                }
            }
        }

        if ([] === $failures) {
            $this->logger?->error(\sprintf(
                'Could not apply the variation "%s" to the media "%s": no registered processor can output any of the "%s" formats from a "%s" one.',
                $transformation->getVariationName(),
                $transformation->getBinary()->getPath() ?? '-',
                implode('", "', $outputFormats),
                $transformation->getInputFormat(),
            ), [
                'media' => $transformation->getBinary()->getPath() ?? '-',
                'variation' => $transformation->getVariationName(),
                'outputFormats' => $outputFormats,
                'registeredProcessors' => array_keys($this->processorContainer->list()),
            ]);

            throw UnprocessableMediaException::noProcessorAvailable($transformation, $outputFormats, $this->processorContainer->list());
        }

        throw UnprocessableMediaException::allProcessorsFailed($transformation, $failures);
    }

    private function runPostProcessors(Transformation $transformation, Binary $binary): Binary
    {
        foreach ($this->postProcessorContainer->getPostProcessors($binary->getFormat()) as $postProcessor) {
            $postProcessorOptions = $transformation->getPostProcessorOptions($postProcessor->getName());
            $binary = $postProcessor->process(
                $binary,
                $postProcessorOptions,
            );
            $this->transformationDataHolder?->addPostProcessorStep($transformation->getMediaVariation(), \sprintf(
                'Executed the "%s" post-processor',
                $postProcessor->getName(),
            ), $postProcessorOptions);
        }

        return $binary;
    }

    private function runPreProcessors(Transformation $transformation): void
    {
        $mediaVariation = $transformation->getMediaVariation();

        foreach ($mediaVariation->getVariation()->getPreProcessors() as $preProcessor) {
            $metadata = [];

            try {
                $transformation->setBinary($preProcessor->process(
                    $transformation->getBinary(),
                    $mediaVariation,
                ));
            } catch (\Throwable $e) {
                $this->logger?->error(\sprintf(
                    'Error while processing pre-processor "%s" for media "%s": %s',
                    $preProcessor::class,
                    $mediaVariation->getMedia()->getPath(),
                    $e->getMessage(),
                ));
                $metadata['exception'] = $e->getMessage();

                continue;
            } finally {
                $this->transformationDataHolder?->addPreProcessorStep($mediaVariation, \sprintf(
                    'Executed the "%s" pre-processor',
                    $preProcessor::class,
                ), $metadata);
            }
        }
    }
}
