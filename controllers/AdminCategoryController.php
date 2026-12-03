<?php

declare(strict_types=1);

/** admin/categories.php: add, rename and delete categories (rules in the Category model). */
final class AdminCategoryController extends Controller
{
    public function index(): void
    {
        $this->requireAdmin();
        $categoryModel = new Category(Database::connection());
        $errors = [];
        $editId = $this->intParam($_GET, 'edit');

        if ($this->isPost()) {
            $this->requireCsrf();
            $action = (string) ($_POST['action'] ?? '');
            try {
                if ($action === 'create') {
                    $categoryModel->create((string) ($_POST['name'] ?? ''));
                    Flash::set('success', 'Category added.');
                } elseif ($action === 'rename') {
                    $categoryModel->rename($this->intParam($_POST, 'category_id') ?? 0, (string) ($_POST['name'] ?? ''));
                    Flash::set('success', 'Category renamed.');
                } elseif ($action === 'delete') {
                    $categoryModel->delete($this->intParam($_POST, 'category_id') ?? 0);
                    Flash::set('success', 'Category deleted.');
                }
                $this->redirect('admin/categories.php');
            } catch (ValidationException $e) {
                $errors = $e->getErrors();
                if ($action === 'rename') {
                    $editId = $this->intParam($_POST, 'category_id');
                }
                if ($action === 'delete') {
                    Flash::set('error', $e->getMessage());
                    $this->redirect('admin/categories.php');
                }
            }
        }

        $this->adminPage('admin/categories', [
            'categories'   => $categoryModel->getAllWithCounts(),
            'errors'       => $errors,
            'editId'       => $editId,
            // The forms show the typed name again after an error.
            'createFailed' => ($_POST['action'] ?? '') === 'create',
            'postedName'   => $_POST['name'] ?? null,
        ], ['pageTitle' => 'Categories', 'adminPage' => 'categories']);
    }
}
