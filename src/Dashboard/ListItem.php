<?php

namespace BrendonPietro\AdminPanel\Dashboard;

/**
 * A row of a list widget:
 *
 *     ListItem::make($order->customer->name)
 *         ->subtitle($order->product_summary)
 *         ->meta($order->delivery_at->format('H:i'))
 *         ->badge(__('orders.status.ready'), 'success')
 *         ->url(route('orders.show', $order));
 */
final class ListItem
{
    private ?string $subtitle = null;

    private ?string $meta = null;

    private ?string $badge = null;

    private string $badgeTone = 'neutral';

    private ?string $url = null;

    private function __construct(public readonly string $title) {}

    public static function make(string $title): self
    {
        return new self($title);
    }

    /** A second, muted line. */
    public function subtitle(?string $subtitle): self
    {
        $this->subtitle = $subtitle;

        return $this;
    }

    /** Text on the right, e.g. a date or an amount. */
    public function meta(?string $meta): self
    {
        $this->meta = $meta;

        return $this;
    }

    /**
     * @param  string  $tone  neutral, primary, success, warning, danger or info
     */
    public function badge(?string $label, string $tone = 'neutral'): self
    {
        $this->badge = $label;
        $this->badgeTone = $tone;

        return $this;
    }

    public function url(?string $url): self
    {
        $this->url = $url;

        return $this;
    }

    public function getSubtitle(): ?string
    {
        return $this->subtitle;
    }

    public function getMeta(): ?string
    {
        return $this->meta;
    }

    public function getBadge(): ?string
    {
        return $this->badge;
    }

    public function getBadgeTone(): string
    {
        return $this->badgeTone;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }
}
