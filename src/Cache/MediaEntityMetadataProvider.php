<?php

namespace JoliCode\MediaBundle\Cache;

use Doctrine\Bundle\DoctrineBundle\Registry;
use JoliCode\MediaBundle\DeleteBehavior\Attribute\MediaDeleteBehavior;
use JoliCode\MediaBundle\DeleteBehavior\Strategy;
use JoliCode\MediaBundle\Doctrine\Types;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The cache only saves the computation: when it is empty, the metadata is computed again.
 */
readonly class MediaEntityMetadataProvider
{
    private const DELETE_BEHAVIORS_CACHE_KEY = 'joli_media.media_entity_metadata.delete_behaviors';

    private const MEDIA_FIELDS_CACHE_KEY = 'joli_media.media_entity_metadata.media_fields';

    public function __construct(
        private Registry $managerRegistry,
        private CacheInterface $cache,
    ) {
    }

    /**
     * @return array<string, array<class-string, array<string, Strategy>>> indexed by object manager, entity and field
     */
    public function getDeleteBehaviors(): array
    {
        return $this->cache->get(self::DELETE_BEHAVIORS_CACHE_KEY, $this->computeDeleteBehaviors(...));
    }

    /**
     * @return MediaEntityMetadata[]
     */
    public function getMediaFields(): array
    {
        return $this->cache->get(self::MEDIA_FIELDS_CACHE_KEY, $this->computeMediaFields(...));
    }

    public function refresh(): void
    {
        $this->cache->delete(self::DELETE_BEHAVIORS_CACHE_KEY);
        $this->cache->delete(self::MEDIA_FIELDS_CACHE_KEY);
        $this->getDeleteBehaviors();
        $this->getMediaFields();
    }

    /**
     * @return array<string, array<class-string, array<string, Strategy>>>
     */
    private function computeDeleteBehaviors(): array
    {
        $deleteBehaviors = [];

        foreach ($this->managerRegistry->getManagers() as $objectManagerName => $objectManager) {
            foreach ($objectManager->getMetadataFactory()->getAllMetadata() as $classMetadata) {
                foreach ($classMetadata->getReflectionClass()->getProperties() as $property) {
                    foreach ($property->getAttributes(MediaDeleteBehavior::class) as $attribute) {
                        $fieldName = $property->getName();

                        if (!$classMetadata->hasField($fieldName) || !\in_array($classMetadata->getTypeOfField($fieldName), Types::MEDIA_TYPES, true)) {
                            throw new \RuntimeException(\sprintf('The field "%s" of the entity "%s" is not defined as a media field.', $fieldName, $classMetadata->getName()));
                        }

                        $deleteBehaviors[$objectManagerName][$classMetadata->getName()][$fieldName] = $attribute->newInstance()->strategy;
                    }
                }
            }
        }

        return $deleteBehaviors;
    }

    /**
     * @return MediaEntityMetadata[]
     */
    private function computeMediaFields(): array
    {
        $mediaFields = [];

        foreach ($this->managerRegistry->getManagers() as $objectManagerName => $objectManager) {
            foreach ($objectManager->getMetadataFactory()->getAllMetadata() as $classMetadata) {
                foreach ($classMetadata->getFieldNames() as $fieldName) {
                    if (\in_array($classMetadata->getTypeOfField($fieldName), Types::MEDIA_TYPES, true)) {
                        $mediaFields[] = new MediaEntityMetadata($objectManagerName, $classMetadata->getName(), $fieldName);
                    }
                }
            }
        }

        return $mediaFields;
    }
}
