<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Persistence\Repository;

use App\Tests\TestHelperTrait;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Exception\SlugTaken;
use App\Domain\Link\Port\LinkRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Tests of the writes of DoctrineLinkRepository the unique indexes refuse, on the links of LinkFixture.
 *
 * @author Claude
 */
final class DoctrineLinkRepositoryTest extends KernelTestCase
{
    use TestHelperTrait;

    private LinkRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        self::loadFixtures(self::bootKernel()->getProjectDir());

        $this->repository = self::getContainer()->get(LinkRepository::class);
    }

    /**
     * Builds a link that is not saved yet.
     *
     * @author Claude
     */
    private static function createLink(string $slug, ?Uuid $id = null): Link
    {
        $link = new Link($id);
        $link->url = 'https://www.example.com/';
        $link->slug = $slug;

        return $link;
    }

    /**
     * Two requests for one slug may both find it free: the second write reaches the unique index.
     */
    public function testSaveSlugTakenMeanwhile(): void
    {
        $this->expectException(SlugTaken::class);

        $this->repository->save(self::createLink('test1'));
    }

    public function testSaveOtherViolation(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        $this->repository->save(self::createLink('new-slug', new Uuid('0196cb17-b0f8-7e9c-b381-ef17aa05f3d9')));
    }
}
