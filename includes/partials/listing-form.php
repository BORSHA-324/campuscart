<?php

/*
 * Shared form for sell.php (create) and edit-listing.php (edit).
 * Expects: $values (form values), $errors, $categories, $selectedCourses,
 *          $existingImages (edit only), $formAction, $submitLabel, $aiEnabled
 */

$existingImages ??= [];
$removeImages = array_map('intval', (array) ($values['remove_images'] ?? []));
$slotsLeft = Listing::MAX_IMAGES - count($existingImages);
$maxMb = Env::getInt('UPLOAD_MAX_FILE_MB', 5);
?>
<?php if ($errors) : ?>
    <div class="alert alert-danger" role="alert" data-testid="form-errors">
        <strong>Please fix the highlighted fields.</strong>
        <?php if (isset($errors['listing'])) :
            ?><div><?= e($errors['listing']) ?></div><?php
        endif; ?>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($formAction) ?>" enctype="multipart/form-data" novalidate id="listingForm" data-testid="listing-form"
      data-max-images="<?= Listing::MAX_IMAGES ?>" data-existing-images="<?= count($existingImages) ?>" data-max-mb="<?= $maxMb ?>">
    <?= csrf_field() ?>
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="surface surface-pad mb-4">
                <h2 class="h5 mb-3">Item details</h2>
                <div class="mb-3">
                    <label for="title" class="form-label required">Title</label>
                    <input type="text" class="form-control<?= field_class($errors, 'title') ?>" id="title" name="title" value="<?= old($values, 'title') ?>"
                           required minlength="5" maxlength="150" placeholder="e.g. Casio fx-991EX scientific calculator">
                    <?= field_error($errors, 'title') ?>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="category_id" class="form-label required">Category</label>
                        <select class="form-select<?= field_class($errors, 'category_id') ?>" id="category_id" name="category_id" required>
                            <option value="">Choose a category</option>
                            <?php foreach ($categories as $cat) : ?>
                                <option value="<?= (int) $cat['id'] ?>"<?= (string) ($values['category_id'] ?? '') === (string) $cat['id'] ? ' selected' : '' ?>><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'category_id') ?>
                    </div>
                    <div class="col-md-6">
                        <label for="item_condition" class="form-label required">Condition</label>
                        <select class="form-select<?= field_class($errors, 'item_condition') ?>" id="item_condition" name="item_condition" required>
                            <option value="">Choose a condition</option>
                            <?php foreach (Listing::CONDITIONS as $key => $label) : ?>
                                <option value="<?= e($key) ?>"<?= ($values['item_condition'] ?? '') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'item_condition') ?>
                    </div>
                </div>

                <div class="mb-1">
                    <div class="d-flex justify-content-between align-items-end gap-2 mb-1">
                        <label for="description" class="form-label required mb-0">Description</label>
                        <?php if ($aiEnabled) : ?>
                            <button type="button" class="btn btn-ai btn-sm" id="aiDescribeBtn" data-testid="ai-describe">
                                <i class="bi bi-stars me-1" aria-hidden="true"></i>Write with AI
                            </button>
                        <?php endif; ?>
                    </div>
                    <textarea class="form-control<?= field_class($errors, 'description') ?>" id="description" name="description" rows="7"
                              required minlength="20" maxlength="5000" aria-describedby="descriptionHelp"
                              placeholder="What is it, how much was it used, any marks or missing parts, edition or model…"><?= old($values, 'description') ?></textarea>
                    <?= field_error($errors, 'description') ?>
                    <div class="d-flex justify-content-between form-text" id="descriptionHelp">
                        <span><?= $aiEnabled ? 'Tip: write a few honest notes, then let AI tidy them up. Always review the result.' : 'Be honest about the condition. Good descriptions sell faster.' ?></span>
                        <span><span id="descriptionCount">0</span>/5000</span>
                    </div>
                </div>
                <div id="aiDescribeResult" class="mt-3" hidden></div>
            </div>

            <div class="surface surface-pad mb-4">
                <h2 class="h5 mb-1">Photos</h2>
                <p class="text-muted small">Up to <?= Listing::MAX_IMAGES ?> photos, JPG, PNG, WebP or GIF, max <?= $maxMb ?> MB each. The first photo is the cover.</p>

                <?php if ($existingImages) : ?>
                    <div class="image-previews mb-3" aria-label="Current photos">
                        <?php foreach ($existingImages as $i => $img) : ?>
                            <div class="image-preview<?= in_array((int) $img['id'], $removeImages, true) ? ' is-removed' : '' ?>">
                                <img src="<?= e(image_url($img['file_path'])) ?>" alt="Current photo <?= $i + 1 ?>">
                                <?php if ($i === 0) :
                                    ?><span class="badge text-bg-primary cover-label">Cover</span><?php
                                endif; ?>
                                <label class="remove-toggle">
                                    <input type="checkbox" name="remove_images[]" value="<?= (int) $img['id'] ?>" class="form-check-input mt-0"
                                           <?= in_array((int) $img['id'], $removeImages, true) ? 'checked' : '' ?> data-remove-image>
                                    Remove
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="dropzone<?= isset($errors['images']) ? ' border-danger' : '' ?>" id="dropzone">
                    <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                    <p class="fw-semibold mb-1 mt-2">Drag photos here or click to choose</p>
                    <p class="small text-muted mb-0" id="slotsInfo"><?= max(0, $slotsLeft) ?> photo slot(s) left</p>
                    <label for="images" class="visually-hidden">Add photos</label>
                    <input type="file" id="images" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple data-testid="image-input">
                </div>
                <?php if (isset($errors['images'])) : ?>
                    <div class="text-danger small mt-2" role="alert" data-testid="image-error"><?= e($errors['images']) ?></div>
                <?php endif; ?>
                <div class="image-previews mt-3" id="newPreviews" aria-live="polite"></div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="surface surface-pad mb-4">
                <h2 class="h5 mb-3">Price</h2>
                <label for="price" class="form-label required">Price (<?= e(Env::get('CURRENCY_SYMBOL', '৳')) ?>)</label>
                <input type="text" inputmode="decimal" class="form-control form-control-lg<?= field_class($errors, 'price') ?>" id="price" name="price"
                       value="<?= old($values, 'price') ?>" required placeholder="0 for free" aria-describedby="priceHelp">
                <?= field_error($errors, 'price') ?>
                <div class="form-text" id="priceHelp">Enter 0 to give it away for free.</div>
                <?php if ($aiEnabled) : ?>
                    <button type="button" class="btn btn-outline-primary btn-sm w-100 mt-3" id="aiPriceBtn" data-testid="ai-price">
                        <i class="bi bi-stars me-1" aria-hidden="true"></i>Suggest a price
                    </button>
                    <div id="aiPriceResult" class="mt-3" hidden></div>
                <?php else : ?>
                    <p class="small text-muted mt-3 mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>AI price suggestions are off because no Gemini API key is configured.</p>
                <?php endif; ?>
            </div>

            <div class="surface surface-pad mb-4">
                <h2 class="h5 mb-1">Contact</h2>
                <p class="text-muted small">Buyers can always email or message you on CampusCart.</p>
                <label for="contact_phone" class="form-label">Phone number <span class="text-muted fw-normal">(optional)</span></label>
                <input type="tel" class="form-control<?= field_class($errors, 'contact_phone') ?>" id="contact_phone" name="contact_phone"
                       value="<?= old($values, 'contact_phone') ?>" maxlength="25" autocomplete="tel" inputmode="tel"
                       placeholder="e.g. 01712-345678" aria-describedby="phoneHelp" data-testid="contact-phone">
                <?= field_error($errors, 'contact_phone') ?>
                <div class="form-text" id="phoneHelp">Shown only to logged-in students, with a Call button. Leave empty to hide it.</div>
            </div>

            <div class="surface surface-pad mb-4">
                <h2 class="h5 mb-1">Related courses</h2>
                <p class="text-muted small">Optional. Helps students of these courses find your item.</p>
                <label for="courseSearch" class="visually-hidden">Search courses</label>
                <input type="search" class="form-control" id="courseSearch" placeholder="Search e.g. CSE101 or Physics" autocomplete="off" data-testid="course-search">
                <div class="list-group course-picker-results mt-2" id="courseResults" role="listbox" aria-label="Matching courses"></div>
                <div class="d-flex flex-wrap gap-2 mt-3" id="selectedCourses" data-testid="selected-courses">
                    <?php foreach ($selectedCourses as $course) : ?>
                        <span class="course-chip" data-course-id="<?= (int) $course['id'] ?>">
                            <strong><?= e($course['course_code']) ?></strong> <?= e($course['course_name']) ?>
                            <input type="hidden" name="course_ids[]" value="<?= (int) $course['id'] ?>">
                            <button type="button" class="btn-close btn-sm ms-1" aria-label="Remove <?= e($course['course_code']) ?>" data-remove-course></button>
                        </span>
                    <?php endforeach; ?>
                </div>
                <?php if (isset($errors['courses'])) :
                    ?><div class="text-danger small"><?= e($errors['courses']) ?></div><?php
                endif; ?>
            </div>

            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary btn-lg" data-loading-text="Saving…" data-testid="listing-submit"><?= e($submitLabel) ?></button>
                <a href="<?= e(url('my-listings.php')) ?>" class="btn btn-light">Cancel</a>
            </div>
        </div>
    </div>
</form>
