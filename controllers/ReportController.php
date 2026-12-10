<?php

declare(strict_types=1);

/**
 * POST api/report.php  {listing_id, reason}
 * One report per user per listing; the 3rd distinct report hides the listing
 * (the rules are in the Report model). The pop-up form is part of views/listings/show.
 */
final class ReportController extends Controller
{
    // Limit report spam: 20 reports per user per hour.
    private const MAX_PER_HOUR = 20;
    private const WINDOW = 3600;

    public function store(): void
    {
        $this->requireApiPost();
        $user = $this->requireApiLogin();
        $input = $this->input();

        $limiter = RateLimiter::default();
        $key = 'report:' . $user['id'];
        if (!$limiter->attempt($key, self::MAX_PER_HOUR, self::WINDOW)) {
            $this->rateLimited($limiter->retryAfter($key, self::WINDOW));
        }

        $listingId = $this->intParam($input, 'listing_id');
        if ($listingId === null) {
            $this->jsonError('Invalid request.', 422);
        }

        try {
            $result = (new Report(Database::connection()))->create($listingId, (int) $user['id'], (string) ($input['reason'] ?? ''));
        } catch (ValidationException $e) {
            $this->jsonError($e->getMessage(), 422, ['errors' => $e->getErrors()]);
        }

        $this->json([
            'ok'      => true,
            'hidden'  => $result['hidden'],
            'message' => 'Thank you. Your report was sent to the administrators.',
        ]);
    }
}
