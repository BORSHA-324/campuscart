<?php

declare(strict_types=1);

/**
 * Validates and stores listing photos.
 *
 * Security rules:
 *  - The real file type is detected from the file content (finfo + getimagesize),
 *    never from the browser's MIME type or the file name.
 *  - The original extension must also be an image extension.
 *  - Files are saved under a random name with an extension chosen by us.
 *  - Files containing PHP code are rejected; uploads/ also has PHP disabled.
 *  - All files are checked before any is saved (all-or-nothing).
 */
class ImageUploader
{
    public const MIME_TO_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    private const MAX_DIMENSION = 10000;
    private const RELATIVE_DIR = 'uploads/listings';

    /** @var callable(string): bool */
    private $isUploadedFile;
    /** @var callable(string, string): bool */
    private $moveFile;

    /**
     * $isUploadedFile and $moveFile default to PHP's upload functions;
     * tests replace them because CLI tests cannot make real HTTP uploads.
     */
    public function __construct(
        private string $projectRoot,
        private int $maxBytes,
        ?callable $isUploadedFile = null,
        ?callable $moveFile = null
    ) {
        $this->isUploadedFile = $isUploadedFile ?? 'is_uploaded_file';
        $this->moveFile = $moveFile ?? 'move_uploaded_file';
    }

    public static function default(): self
    {
        return new self(APP_ROOT, max(1, Env::getInt('UPLOAD_MAX_FILE_MB', 5)) * 1024 * 1024);
    }

    /**
     * Turns PHP's $_FILES['images'] structure (arrays of names, tmp_names, ...)
     * into a list of files. Empty file inputs are skipped.
     */
    public static function normaliseFiles(?array $files): array
    {
        if ($files === null || !isset($files['name'])) {
            return [];
        }
        $list = [];
        $names = (array) $files['name'];
        foreach (array_keys($names) as $i) {
            $error = (int) ((array) $files['error'])[$i];
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $list[] = [
                'name'     => (string) $names[$i],
                'tmp_name' => (string) ((array) $files['tmp_name'])[$i],
                'error'    => $error,
                'size'     => (int) ((array) $files['size'])[$i],
            ];
        }
        return $list;
    }

    /**
     * Checks every file. Returns [['tmp_name' => ..., 'extension' => ...], ...]
     * or throws ValidationException(['images' => message]).
     */
    public function validate(array $files, int $slotsLeft): array
    {
        if (count($files) > $slotsLeft) {
            throw new ValidationException(['images' => $slotsLeft <= 0
                ? 'This listing already has the maximum number of photos.'
                : 'You can add at most ' . $slotsLeft . ' more photo(s).']);
        }

        $valid = [];
        foreach ($files as $file) {
            // The original name is only used in error messages (escaped when shown).
            $label = '"' . mb_substr(basename($file['name']), 0, 60) . '"';

            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new ValidationException(['images' => $label . ': ' . self::uploadErrorMessage($file['error'], $this->maxBytes)]);
            }
            if (!($this->isUploadedFile)($file['tmp_name'])) {
                throw new ValidationException(['images' => $label . ' was not uploaded correctly.']);
            }
            $size = filesize($file['tmp_name']);
            if ($size === false || $size === 0 || $size > $this->maxBytes) {
                throw new ValidationException(['images' => $label . ' is larger than ' . self::megabytes($this->maxBytes) . '.']);
            }

            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                throw new ValidationException(['images' => $label . ' is not a JPG, PNG, WebP or GIF image.']);
            }

            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            if (!isset(self::MIME_TO_EXTENSION[$mime])) {
                throw new ValidationException(['images' => $label . ' is not a real image file.']);
            }

            $info = @getimagesize($file['tmp_name']);
            if (
                $info === false || ($info['mime'] ?? '') !== $mime
                || $info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_DIMENSION || $info[1] > self::MAX_DIMENSION
            ) {
                throw new ValidationException(['images' => $label . ' could not be read as an image.']);
            }

            if (self::containsCode($file['tmp_name'])) {
                throw new ValidationException(['images' => $label . ' contains code and was rejected.']);
            }

            $valid[] = ['tmp_name' => $file['tmp_name'], 'extension' => self::MIME_TO_EXTENSION[$mime]];
        }
        return $valid;
    }

    /**
     * Moves validated files into uploads/listings with random names.
     * Returns relative paths. If one move fails, already-moved files are deleted.
     */
    public function store(array $validated): array
    {
        $directory = $this->projectRoot . '/' . self::RELATIVE_DIR;
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $stored = [];
        foreach ($validated as $file) {
            $relative = self::RELATIVE_DIR . '/' . bin2hex(random_bytes(16)) . '.' . $file['extension'];
            if (!($this->moveFile)($file['tmp_name'], $this->projectRoot . '/' . $relative)) {
                $this->deleteFiles($stored);
                throw new RuntimeException('Could not save an uploaded image.');
            }
            $stored[] = $relative;
        }
        return $stored;
    }

    /**
     * Deletes stored images. Only paths that match our own naming pattern are
     * touched, so a manipulated path can never delete other files.
     */
    public function deleteFiles(array $relativePaths): void
    {
        foreach ($relativePaths as $relative) {
            if (!preg_match('#^uploads/listings/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', (string) $relative)) {
                continue;
            }
            $full = $this->projectRoot . '/' . $relative;
            if (is_file($full)) {
                unlink($full);
            }
        }
    }

    /** Rejects "polyglot" files: valid images that also contain PHP or script code. */
    private static function containsCode(string $path): bool
    {
        $content = (string) file_get_contents($path);
        return (bool) preg_match('/<\?php|<\?=|<script\b/i', $content);
    }

    public static function uploadErrorMessage(int $error, int $maxBytes): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'the file is larger than ' . self::megabytes($maxBytes) . '.',
            UPLOAD_ERR_PARTIAL => 'the upload was interrupted. Please try again.',
            default => 'the upload failed. Please try again.',
        };
    }

    private static function megabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1048576, 1), '0'), '.') . ' MB';
    }
}
