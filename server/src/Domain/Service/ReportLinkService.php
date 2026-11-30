<?php

namespace App\Domain\Service;

use App\Kernel;
use App\Domain\Entity\Link;
use Psr\Log\LoggerInterface;
use App\Domain\Entity\Report;
use App\Domain\Enum\LinkEvent;
use App\Domain\Enum\ReportStatus;
use App\Domain\Factory\ReportFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Notifier\LinkEventNotifier;
use App\Infrastructure\Repository\ReportRepository;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Infrastructure\Exception\DataValidationException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Files the report of a visitor against a link.
 */
final readonly class ReportLinkService
{
    private const int MAX_REPORTS_PER_LINK = 3;
    private ReportRepository $repository;

    public function __construct(
        private LoggerInterface $logger,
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
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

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
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $result = $this->repository->findOneBy(['link' => $link, 'email' => $email]);

        if (!empty($result)) {
            throw new ConflictHttpException($this->translator->trans('duplicated', domain: 'report'));
        }
    }

    /**
     * @throws AccessDeniedHttpException When the link targets a trusted domain.
     */
    private function checkTrustedLink(Link $link): void
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        if ($link->trusted) {
            throw new AccessDeniedHttpException($this->translator->trans('trusted_link', domain: 'report'));
        }
    }

    /**
     * Only pending reports count: once an administrator has reviewed them, the link can be reported again.
     * @throws TooManyRequestsHttpException When the link already has the maximum number of pending reports.
     */
    private function checkMaximumReports(Link $link): void
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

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
    public function createReport(Request $request, Link $link): Report
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $this->checkTrustedLink($link);
        $this->checkMaximumReports($link);

        $payload = $request->getPayload();

        $email = $payload->getString('email') ?: null;
        $reason = $payload->getString('reason');

        $report = ReportFactory::create($link, $reason, $email, $request->getLocale());

        $this->validateReport($report);

        if (!empty($report->email)) {
            $this->checkReportExists($link, $report->email);
        }

        $this->repository->save($report, true);
        $this->notifier->notify(LinkEvent::Reported, $link, ['report' => $report->id, 'reason' => $report->reason]);

        return $report;
    }
}
