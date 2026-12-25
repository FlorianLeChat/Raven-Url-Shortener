<?php

declare(strict_types=1);

namespace App\Domain\Statistics\Port;

use DateTimeImmutable;
use App\Domain\Link\Entity\Link;
use App\Domain\Statistics\ValueObject\Period;
use App\Domain\Statistics\ValueObject\TopLink;
use App\Domain\Statistics\ValueObject\Visitor;
use App\Domain\Statistics\Enum\VisitDimension;

/**
 * Storage of the visits counted by group (see VisitCount). Each method reads the visits of one link, or of every
 *  link when none is given.
 *
 * @author Claude
 */
interface VisitCountRepository
{
    /**
     * Adds a visit to the group of the visitor on the day, in a single write: two concurrent visits both count.
     *  Past the hosts a link counts apart on a day (see StatisticsSettings), a new host counts as
     *  VisitCount::OTHER_REFERRERS.
     */
    public function record(Link $link, Visitor $visitor, DateTimeImmutable $day): void;

    /**
     * Counts the visits by day over the period, the days without a visit left out.
     *
     * @return array<string, int> Visits by day (`Y-m-d`).
     */
    public function countByDay(Period $period, ?Link $link = null): array;

    /**
     * Counts the visits over the period by value of the dimension, the most visits first.
     *
     * @return array<string, int>
     */
    public function countBy(VisitDimension $dimension, Period $period, ?Link $link = null): array;

    /**
     * Counts the visits over the period without a referrer host, then those with one.
     *
     * @return array{direct: int, external: int}
     *
     * @author Claude
     */
    public function countOrigins(Period $period, ?Link $link = null): array;

    /**
     * Finds the referrer hosts that sent the most visits over the period, the most visits first.
     *
     * @return array<string, int> Visits by referrer host.
     *
     * @author Claude
     */
    public function findTopReferrers(Period $period, int $limit, ?Link $link = null): array;

    /**
     * Finds the links visited the most over the period, the most visited first.
     *
     * @return list<TopLink>
     */
    public function findTopLinks(Period $period, int $limit): array;
}
