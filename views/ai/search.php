<?php

/* AI search page. Variables: $query, $examples, $aiConfigured, $error (or null), $results (variables for partials/ai-search-results, or null) */

?>
<main id="main" class="container pb-5">
    <div class="page-header text-center mx-auto" style="max-width: 46rem">
        <span class="eyebrow"><i class="bi bi-stars" aria-hidden="true"></i>Smart search</span>
        <h1 class="mt-2">Tell us what you need</h1>
        <p class="text-muted">Write it like you would ask a friend. We turn it into filters and show real listings from CampusCart.</p>
        <?php if (!$aiConfigured) : ?>
            <div class="notice notice-muted text-start small mt-3"><i class="bi bi-info-circle" aria-hidden="true"></i><div>AI is not configured on this server, so your words are used for a normal keyword search.</div></div>
        <?php endif; ?>
        <form class="hero-search mx-auto mt-4" action="<?= e(url('ai-search.php')) ?>" method="get" id="aiSearchForm" role="search">
            <i class="bi bi-stars" aria-hidden="true"></i>
            <label for="aiQuery" class="visually-hidden">Describe what you are looking for</label>
            <input type="search" class="form-control" id="aiQuery" name="q" value="<?= e($query) ?>" maxlength="200" required
                   placeholder="e.g. programming books for first semester CSE" data-testid="ai-query">
            <button class="btn btn-ai px-4" type="submit" data-testid="ai-search-submit">Search</button>
        </form>
        <div class="d-flex flex-wrap justify-content-center gap-2 mt-3">
            <?php foreach ($examples as $example) : ?>
                <a class="filter-chip text-decoration-none" href="<?= e(url('ai-search.php', ['q' => $example])) ?>" data-example="<?= e($example) ?>"><?= e($example) ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <div id="aiResults" aria-live="polite" data-testid="ai-results">
        <?php if ($error) : ?>
            <div class="alert alert-warning"><?= e($error) ?></div>
        <?php elseif ($results) : ?>
            <?php View::render('partials/ai-search-results', $results); ?>
        <?php endif; ?>
    </div>
</main>
