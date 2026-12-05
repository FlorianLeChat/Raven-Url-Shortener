<?php

declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Entity\Link;
use App\Domain\Entity\Report;
use App\Domain\Enum\LinkEvent;
use App\Domain\Enum\ReportStatus;
use App\Domain\Factory\ReportFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use App\Action\Request\ReportLinkRequest;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Notifier\LinkEventNotifier;
use App\Infrastructure\Repository\ReportRepository;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Infrastructure\Exception\DataValidationException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Files the report of a visitor against a link. A trusted link can be reported like any other:
 *  a trusted domain can still host a harmful page.
 */
final readonly class ReportLinkService
{
    private const int MAX_REPORTS_PER_LINK = 3;
    private ReportRepository $repository;

    public function __construct(
        private ValidatorInterface $validator,
        private LinkEventNotifier $notifier,
        private TranslatorInterface $translator,
        private EntityManagerInterface $entityManager
    ) {
        $this->repository = $this->entityManager->getRepository(Report::class);
    }

    /**
     * Runs the entity constraints on the report.
     * @throws DataValidationException When at least one constraint fails, with every violation by field.
     */
    private function validateReport(Report $report): void
    {
        $errors = [];
        $violations = $this->validator->validate($report);

        foreach ($violations as $violation) {
            $errors[$violation->getPropertyPath()][] = [
                'code' => $violation->getConstraint()?->getErrorName($violation->getCode() ?? '') ?? '',
                'value' => $violation->getInvalidValue(),
                'message' => $violation->getMessage()
            ];
        }

        if (!empty($errors)) {
            throw new DataValidationException($errors);
        }
    }

    /**
     * @throws ConflictHttpException When this email address has already reported the link.
     */
    private function checkReportExists(Link $link, string $email): void
    {
        $result = $this->repository->findOneBy(['link' => $link, 'email' => $email]);

        if (!empty($result)) {
            throw new ConflictHttpException($this->translator->trans('duplicated', domain: 'report'));
        }
    }

    /**
     * Only pending reports count: once an administrator has reviewed them, the link can be reported again.
     * @throws TooManyRequestsHttpException When the link already has the maximum number of pending reports.
     */
    private function checkMaximumReports(Link $link): void
    {
        $reports = $this->repository->count(['link' => $link, 'status' => ReportStatus::Pending]);

        if ($reports >= self::MAX_REPORTS_PER_LINK) {
            throw new TooManyRequestsHttpException(message: $this->translator->trans('maximum_reached', [
                '%max%' => self::MAX_REPORTS_PER_LINK
            ], 'report'));
        }
    }

    /**
     * Validates and saves the report. The email address is optional; when given, it can report the link once.
     * The request locale, negotiated from `Accept-Language`, is the language of the review outcome email.
     * `link.reported` reaches the operator only, with the reason but never the email address of the reporter.
     * @throws UniqueConstraintViolationException|ORMException
     */
    public function createReport(Request $request, Link $link, ReportLinkRequest $input): Report
    {
        $this->checkMaximumReports($link);

        $email = $input->email !== '' ? $input->email : null;
        $report = ReportFactory::create($link, $input->reason, $email, $request->getLocale());

        $this->validateReport($report);

        if (!empty($report->email)) {
            $this->checkReportExists($link, $report->email);
        }

        $this->repository->save($report, true);
        $this->notifier->notify(LinkEvent::Reported, $link, ['report' => $report->id, 'reason' => $report->reason]);

        return $report;
    }
}
