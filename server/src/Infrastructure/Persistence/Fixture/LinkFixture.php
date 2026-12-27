<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Fixture;

use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\TrustSource;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Bundle\FixturesBundle\Fixture;

/**
 * Links of the test database, one per state the API has to handle. Their identifiers are fixed so tests can reach them.
 *
 * @author Florian Trayon
 */
final class LinkFixture extends Fixture
{
    /**
     * `test1`: an enabled link, with an API key.
     *
     * @author Florian Trayon
     */
    private function createLinkWithoutIssue(): Link
    {
        $link = new Link(new Uuid('0196cb17-b0f8-7e9c-b381-ef17aa05f3d9'));
        $link->url = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';
        $link->slug = 'test1';
        $link->visitedAt = new DateTimeImmutable();

        $this->addReference("link1", $link);

        return $link;
    }

    /**
     * `test2`: a disabled link, last visited in 2014 so that `app:shortcut-cleanup` deletes it.
     *
     * @author Florian Trayon
     */
    private function createDisabledLink(): Link
    {
        $link = new Link(new Uuid('0196cb17-b0f8-7e9c-b381-ef17aa05f3d0'));
        $link->url = 'https://www.youtube.com/watch?v=oo46pJIPZtk';
        $link->slug = 'test2';
        $link->enabled = false;
        $link->visitedAt = new DateTimeImmutable('2014-01-01 00:00:00');

        $this->addReference("link2", $link);

        return $link;
    }

    /**
     * `test3`: a link reported by ReportFixture, which files its report without ReportFactory.
     *
     * @author Florian Trayon
     */
    private function createReportedLink(): Link
    {
        $link = new Link(new Uuid('0196cb17-b0f8-7e9c-b381-ef17aa05f3d5'));
        $link->url = 'https://www.youtube.com/watch?v=VQRLujxTm3c';
        $link->slug = 'test3';
        $link->visitedAt = new DateTimeImmutable();
        $link->moderation->reported = true;

        $this->addReference("link3", $link);

        return $link;
    }

    /**
     * `test4`: a link targeting a trusted domain, which skips the warning page.
     *
     * @author Florian Trayon
     */
    private function createTrustedLink(): Link
    {
        $link = new Link(new Uuid('0196cb17-b0f8-7e9c-b381-ef17aa05f3d6'));
        $link->url = 'https://www.youtube.com/watch?v=HkJNRcQDE08';
        $link->slug = 'test4';
        $link->trust->grant(TrustSource::Domain);
        $link->visitedAt = new DateTimeImmutable();

        return $link;
    }

    /**
     * `test5`: a link protected by the password `password123`, hashed with a low cost to keep the tests fast.
     *
     * @author Florian Trayon
     */
    private function createPasswordProtectedLink(): Link
    {
        $link = new Link(new Uuid('0196cb17-b0f8-7e9c-b381-ef17aa05f3d7'));
        $link->url = 'https://www.youtube.com/watch?v=PjnXzeUSHUg';
        $link->slug = 'test5';
        $link->password = password_hash('password123', PASSWORD_BCRYPT, ['cost' => 4]);
        $link->visitedAt = new DateTimeImmutable();

        return $link;
    }

    /**
     * Saves the five links.
     *
     * @author Florian Trayon
     */
    public function load(ObjectManager $manager): void
    {
        $manager->persist($this->createLinkWithoutIssue());
        $manager->persist($this->createDisabledLink());
        $manager->persist($this->createReportedLink());
        $manager->persist($this->createTrustedLink());
        $manager->persist($this->createPasswordProtectedLink());
        $manager->flush();
    }
}
