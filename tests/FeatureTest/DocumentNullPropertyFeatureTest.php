<?php

declare(strict_types=1);

namespace Syndesi\MongoEntityManager\Tests\FeatureTest;

use Syndesi\MongoDataStructures\Type\Document;
use Syndesi\MongoEntityManager\Tests\FeatureTestCase;
use Syndesi\MongoEntityManager\Type\EntityManager;

/**
 * A property which is null is not stored: merging it removes the key from the stored document ($unset), creating a
 * document skips it.
 */
class DocumentNullPropertyFeatureTest extends FeatureTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function getRawDocument(string $collection, int|string $identifier): array
    {
        $em = $this->container->get(EntityManager::class);
        $document = $em->getClient()->selectDatabase('test')->selectCollection($collection)->findOne(['_id' => $identifier]);
        $this->assertNotNull($document);

        return $document->getArrayCopy();
    }

    public function testMergeWithNullPropertyRemovesTheStoredKey(): void
    {
        $em = $this->container->get(EntityManager::class);
        $document = (new Document())
            ->setCollection('test')
            ->setIdentifier(1)
            ->addProperty('keep', 'kept')
            ->addProperty('remove', 'to be removed');
        $em->create($document);
        $em->flush();

        $document->addProperty('remove', null);
        $em->merge($document);
        $em->flush();

        $raw = $this->getRawDocument('test', 1);
        $this->assertArrayNotHasKey('remove', $raw);
        $this->assertSame('kept', $raw['keep']);
        $this->assertFalse($em->getOneByIdentifier('test', 1)->hasProperty('remove'));
    }

    public function testMergeWithOnlyNullPropertiesWorks(): void
    {
        $em = $this->container->get(EntityManager::class);
        $em->create((new Document())->setCollection('test')->setIdentifier(1)->addProperty('a', 'value'));
        $em->flush();

        $em->merge((new Document())->setCollection('test')->setIdentifier(1)->addProperty('a', null));
        $em->flush();

        $this->assertArrayNotHasKey('a', $this->getRawDocument('test', 1));
    }

    public function testMergeWithoutNullPropertiesStillOverwritesAndKeepsOtherKeys(): void
    {
        $em = $this->container->get(EntityManager::class);
        $em->create((new Document())->setCollection('test')->setIdentifier(1)->addProperty('a', 'old')->addProperty('b', 'untouched'));
        $em->flush();

        $em->merge((new Document())->setCollection('test')->setIdentifier(1)->addProperty('a', 'new'));
        $em->flush();

        $raw = $this->getRawDocument('test', 1);
        $this->assertSame('new', $raw['a']);
        $this->assertSame('untouched', $raw['b']);
    }

    public function testMergeCreatingAMissingDocumentSkipsNullProperties(): void
    {
        $em = $this->container->get(EntityManager::class);

        $em->merge((new Document())->setCollection('test')->setIdentifier(1)->addProperty('a', 'value')->addProperty('b', null));
        $em->flush();

        $raw = $this->getRawDocument('test', 1);
        $this->assertSame('value', $raw['a']);
        $this->assertArrayNotHasKey('b', $raw);
    }

    public function testCreateSkipsNullProperties(): void
    {
        $em = $this->container->get(EntityManager::class);

        $em->create((new Document())->setCollection('test')->setIdentifier(1)->addProperty('a', 'value')->addProperty('b', null));
        $em->flush();

        $raw = $this->getRawDocument('test', 1);
        $this->assertSame('value', $raw['a']);
        $this->assertArrayNotHasKey('b', $raw);
    }

    public function testFalsyValuesAreNotTreatedAsNull(): void
    {
        $em = $this->container->get(EntityManager::class);
        $document = (new Document())->setCollection('test')->setIdentifier(1)
            ->addProperty('zero', 0)->addProperty('empty', '')->addProperty('false', false)->addProperty('list', []);

        $em->create($document);
        $em->flush();
        $em->merge($document);
        $em->flush();

        $raw = $this->getRawDocument('test', 1);
        foreach (['zero', 'empty', 'false', 'list'] as $key) {
            $this->assertArrayHasKey($key, $raw);
        }
        $this->assertSame(0, $raw['zero']);
        $this->assertSame('', $raw['empty']);
        $this->assertFalse($raw['false']);
    }
}
