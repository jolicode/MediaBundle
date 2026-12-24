<?php

namespace JoliCode\MediaBundle\Event\Listener;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use JoliCode\MediaBundle\Cache\MediaEntityMetadataProvider;
use JoliCode\MediaBundle\Doctrine\Type\MediaType;
use JoliCode\MediaBundle\Event\PostMoveMediaEvent;
use JoliCode\MediaBundle\Library\LibraryContainer;

readonly class MoveMediaEventListener
{
    public function __construct(
        private Registry $managerRegistry,
        private MediaEntityMetadataProvider $metadataProvider,
        private LibraryContainer $libraryContainer,
    ) {
    }

    public function onMediaPostMove(PostMoveMediaEvent $event): void
    {
        if (!$this->libraryContainer->isDefault($event->originalStorage->getLibrary())) {
            return;
        }

        $metadata = $this->metadataProvider->getMediaFields();
        $mediaType = new MediaType();
        $objectManagers = [];

        try {
            foreach ($metadata as $field) {
                if (!\array_key_exists($field->objectManagerName, $objectManagers)) {
                    /** @var EntityManagerInterface $objectManager */
                    $objectManager = $this->managerRegistry->getManager($field->objectManagerName);
                    $objectManagers[$field->objectManagerName] = $objectManager;
                    $objectManager->getConnection()->beginTransaction();
                } else {
                    $objectManager = $objectManagers[$field->objectManagerName];
                }

                $to = (string) $mediaType->convertToDatabaseValue($event->to, $objectManager->getConnection()->getDatabasePlatform());
                $from = (string) $mediaType->convertToDatabaseValue($event->from, $objectManager->getConnection()->getDatabasePlatform());

                /** @var EntityRepository */
                $repository = $objectManager->getRepository($field->entityName);
                $repository
                    ->createQueryBuilder('e')
                    ->update()
                    ->set(\sprintf('e.%s', $field->fieldName), ':to')
                    ->where(\sprintf('e.%s = :from', $field->fieldName))
                    ->setParameter('from', $from)
                    ->setParameter('to', $to)
                    ->getQuery()
                    ->execute()
                ;
            }

            // Commit the transaction if all operations were successful
            foreach ($objectManagers as $objectManager) {
                $objectManager->getConnection()->commit();
            }
        } catch (\Throwable $throwable) {
            foreach ($objectManagers as $objectManager) {
                // Rollback the transaction in case of an error
                $objectManager->getConnection()->rollBack();
            }

            throw $throwable;
        }
    }
}
