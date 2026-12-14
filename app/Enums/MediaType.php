<?php

namespace App\Enums;

/**
 * Kind of file kept in the Media Library. The extensions, content types and
 * size limit of each type are configured in config/media-library.php.
 */
enum MediaType: string
{
    case Image = 'image';
    case Video = 'video';
    case Pdf = 'pdf';
    case Document = 'document';
    case Spreadsheet = 'spreadsheet';
    case Presentation = 'presentation';

    public function label(): string
    {
        return match ($this) {
            self::Image => 'Image',
            self::Video => 'Video',
            self::Pdf => 'PDF',
            self::Document => 'Word document',
            self::Spreadsheet => 'Spreadsheet',
            self::Presentation => 'Presentation',
        };
    }

    /**
     * Accepted extensions (lowercase, without the dot).
     *
     * @return list<string>
     */
    public function extensions(): array
    {
        return array_keys(config("media-library.types.{$this->value}.extensions", []));
    }

    /**
     * Content types a file with the given extension may be detected as.
     *
     * @return list<string>
     */
    public function mimeTypesFor(string $extension): array
    {
        return config("media-library.types.{$this->value}.extensions.{$extension}", []);
    }

    public function maxKilobytes(): int
    {
        return (int) config("media-library.types.{$this->value}.max_kilobytes", 0);
    }

    /**
     * The type that accepts the extension, or null when the extension is not allowed.
     */
    public static function forExtension(string $extension): ?self
    {
        foreach (self::cases() as $type) {
            if (in_array($extension, $type->extensions(), true)) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Every accepted extension across all types.
     *
     * @return list<string>
     */
    public static function allowedExtensions(): array
    {
        return array_merge(...array_map(fn (self $type): array => $type->extensions(), self::cases()));
    }

    /**
     * Upload limits in the shape the admin panel uses for its client-side pre-check.
     *
     * @return list<array{type: string, label: string, extensions: list<string>, max_bytes: int}>
     */
    public static function uploadRules(): array
    {
        return array_map(fn (self $type): array => [
            'type' => $type->value,
            'label' => $type->label(),
            'extensions' => $type->extensions(),
            'max_bytes' => $type->maxKilobytes() * 1024,
        ], self::cases());
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
