<?php

/* Admin categories. Variables: $categories, $errors, $editId, $createFailed (the add form was sent with errors), $postedName (or null) */

?>
<h1 class="h3 mb-1">Categories</h1>
<p class="text-muted">A category that still has listings cannot be deleted; move or remove its listings first.</p>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="surface p-4">
            <h2 class="h6 mb-3">Add a category</h2>
            <form method="post" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <label for="newName" class="form-label">Name</label>
                <input type="text" class="form-control<?= $createFailed ? field_class($errors, 'name') : '' ?>" id="newName" name="name" maxlength="80" required
                       value="<?= $createFailed ? e($postedName ?? '') : '' ?>" data-testid="new-category">
                <?= $createFailed ? field_error($errors, 'name') : '' ?>
                <button class="btn btn-primary mt-3 w-100" type="submit">Add category</button>
            </form>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="surface">
            <div class="table-responsive">
                <table class="table table-app" data-testid="categories-table">
                    <thead><tr><th scope="col">Name</th><th scope="col">Listings</th><th scope="col">Available</th><th scope="col" class="text-end">Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($categories as $cat) :
                        $inUse = (int) $cat['listing_count'] > 0; ?>
                        <tr>
                            <td>
                                <?php if ($editId === (int) $cat['id']) : ?>
                                    <form method="post" class="d-flex gap-2" novalidate>
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="rename">
                                        <input type="hidden" name="category_id" value="<?= (int) $cat['id'] ?>">
                                        <label class="visually-hidden" for="rename<?= (int) $cat['id'] ?>">New name</label>
                                        <input type="text" class="form-control form-control-sm<?= field_class($errors, 'name') ?>" id="rename<?= (int) $cat['id'] ?>" name="name" value="<?= e($postedName ?? $cat['name']) ?>" maxlength="80" required>
                                        <button class="btn btn-primary btn-sm" type="submit">Save</button>
                                        <a class="btn btn-light btn-sm" href="<?= e(url('admin/categories.php')) ?>">Cancel</a>
                                    </form>
                                    <?php if (isset($errors['name'])) :
                                        ?><div class="text-danger small mt-1"><?= e($errors['name']) ?></div><?php
                                    endif; ?>
                                <?php else : ?>
                                    <i class="bi bi-<?= category_icon($cat['name']) ?> me-2 text-primary" aria-hidden="true"></i><?= e($cat['name']) ?>
                                <?php endif; ?>
                            </td>
                            <td><?= (int) $cat['listing_count'] ?></td>
                            <td><?= (int) $cat['available_count'] ?></td>
                            <td class="text-end">
                                <?php if ($editId !== (int) $cat['id']) : ?>
                                    <div class="d-inline-flex gap-1">
                                        <a class="btn btn-light btn-sm" href="<?= e(url('admin/categories.php', ['edit' => $cat['id']])) ?>">Rename</a>
                                        <form method="post" data-confirm="Delete the category &quot;<?= e($cat['name']) ?>&quot;?" data-confirm-button="Delete">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="category_id" value="<?= (int) $cat['id'] ?>">
                                            <button class="btn btn-outline-danger btn-sm" type="submit" <?= $inUse ? 'disabled title="Has listings"' : '' ?> aria-label="Delete <?= e($cat['name']) ?>"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
