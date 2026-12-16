<?php

namespace App\Services\IdCard;

use App\Services\IdCard\Contracts\IdCardFormatInterface;
use App\Services\IdCard\Formats\PortraitCbseFormat;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class IdCardFormatRegistry
{
    private const SETTINGS_FILE = 'id_card_settings.json';

    /** @var array<string, IdCardFormatInterface> */
    private array $formats = [];

    public function __construct()
    {
        $this->register(new PortraitCbseFormat());
    }

    public function register(IdCardFormatInterface $format): void
    {
        $this->formats[$format->key()] = $format;
    }

    /**
     * @return array<string, IdCardFormatInterface>
     */
    public function all(): array
    {
        return $this->formats;
    }

    public function get(?string $key = null): IdCardFormatInterface
    {
        $key = $key ?: $this->defaultKey();

        if (!isset($this->formats[$key])) {
            throw new InvalidArgumentException("Unknown ID card format [{$key}].");
        }

        return $this->formats[$key];
    }

    public function defaultKey(): string
    {
        return 'portrait_cbse';
    }

    /**
     * Load persisted settings for a format from local storage.
     *
     * @return array<string, mixed>
     */
    public function getSavedConfig(string $formatKey): array
    {
        try {
            if (!Storage::disk('local')->exists(self::SETTINGS_FILE)) {
                return [];
            }
            $decoded = json_decode((string) Storage::disk('local')->get(self::SETTINGS_FILE), true);
            if (is_array($decoded) && isset($decoded[$formatKey]) && is_array($decoded[$formatKey])) {
                return $decoded[$formatKey];
            }
        } catch (\Throwable $e) {
            // Fall back to defaults safely
        }

        return [];
    }

    /**
     * Persist layout, branding, logo, and field toggle settings for a format.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function saveConfig(IdCardFormatInterface $format, array $overrides): array
    {
        $resolved = $this->resolveConfig($format, $overrides, true);

        $all = [];
        try {
            if (Storage::disk('local')->exists(self::SETTINGS_FILE)) {
                $decoded = json_decode((string) Storage::disk('local')->get(self::SETTINGS_FILE), true);
                if (is_array($decoded)) {
                    $all = $decoded;
                }
            }
        } catch (\Throwable $e) {
            $all = [];
        }

        $all[$format->key()] = $resolved;
        Storage::disk('local')->put(
            self::SETTINGS_FILE,
            json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        return $resolved;
    }

    /**
     * Clear saved overrides for a format and return its factory defaults.
     *
     * @return array<string, mixed>
     */
    public function resetConfig(IdCardFormatInterface $format): array
    {
        try {
            if (Storage::disk('local')->exists(self::SETTINGS_FILE)) {
                $decoded = json_decode((string) Storage::disk('local')->get(self::SETTINGS_FILE), true);
                if (is_array($decoded) && isset($decoded[$format->key()])) {
                    unset($decoded[$format->key()]);
                    Storage::disk('local')->put(
                        self::SETTINGS_FILE,
                        json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                    );
                }
            }
        } catch (\Throwable $e) {
            // Ignore cleanup errors
        }

        return $format->defaultConfig();
    }

    /**
     * Normalize user-supplied layout overrides against saved settings and format defaults.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function resolveConfig(IdCardFormatInterface $format, array $overrides = [], bool $useSaved = true): array
    {
        $resolved = $format->defaultConfig();
        if ($useSaved) {
            $saved = $this->getSavedConfig($format->key());
            if (!empty($saved)) {
                $resolved = array_merge($resolved, $saved);
            }
        }

        foreach (['school_name', 'school_address', 'affiliation_no'] as $textKey) {
            if (array_key_exists($textKey, $overrides) && trim((string) $overrides[$textKey]) !== '') {
                $resolved[$textKey] = trim((string) $overrides[$textKey]);
            }
        }

        if (!empty($overrides['logo_path'])) {
            $candidateLogo = ltrim(str_replace('\\', '/', trim((string) $overrides['logo_path'])), '/');
            if (
                !str_contains($candidateLogo, '..')
                && (
                    str_starts_with($candidateLogo, 'assets/backend/images/')
                    || str_starts_with($candidateLogo, 'storage/id_card_logos/')
                )
            ) {
                $resolved['logo_path'] = $candidateLogo;
            }
        }

        if (!empty($overrides['signature_path'])) {
            $candidateSig = ltrim(str_replace('\\', '/', trim((string) $overrides['signature_path'])), '/');
            if (
                !str_contains($candidateSig, '..')
                && (
                    str_starts_with($candidateSig, 'assets/backend/images/')
                    || str_starts_with($candidateSig, 'storage/id_card_signatures/')
                )
            ) {
                $resolved['signature_path'] = $candidateSig;
            }
        }

        foreach (['accent_primary', 'accent_secondary'] as $colorKey) {
            $candidate = trim((string) ($overrides[$colorKey] ?? ''));
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $candidate)) {
                $resolved[$colorKey] = $candidate;
            }
        }

        foreach ([
            'show_session',
            'show_father_name',
            'show_mother_name',
            'show_dob',
            'show_blood_group',
            'show_contact',
            'show_address',
            'show_signature',
        ] as $boolKey) {
            if (array_key_exists($boolKey, $overrides)) {
                $resolved[$boolKey] = filter_var($overrides[$boolKey], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $resolved;
    }
}
