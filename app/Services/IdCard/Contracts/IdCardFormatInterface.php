<?php

namespace App\Services\IdCard\Contracts;

interface IdCardFormatInterface
{
    /**
     * Unique machine identifier for this format (e.g. 'portrait_cbse').
     */
    public function key(): string;

    /**
     * Human-readable format name shown in the admin panel.
     */
    public function name(): string;

    /**
     * Short description of dimensions and usage.
     */
    public function description(): string;

    /**
     * Orientation ('portrait' or 'landscape').
     */
    public function orientation(): string;

    /**
     * Physical card specifications in millimeters and 300 DPI pixels.
     *
     * @return array{
     *     width_mm: float,
     *     height_mm: float,
     *     width_cm: float,
     *     height_cm: float,
     *     width_px_300dpi: int,
     *     height_px_300dpi: int,
     *     corner_radius_mm: float,
     *     photo_width_mm: float,
     *     photo_height_mm: float,
     *     a4_columns: int,
     *     a4_rows: int,
     *     a4_gap_x_mm: float,
     *     a4_gap_y_mm: float
     * }
     */
    public function dimensions(): array;

    /**
     * Default layout/branding options for this format.
     *
     * @return array<string, mixed>
     */
    public function defaultConfig(): array;

    /**
     * Blade view name responsible for rendering a single ID card instance.
     */
    public function cardView(): string;
}
