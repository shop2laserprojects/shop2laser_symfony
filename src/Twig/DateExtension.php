<?php

namespace App\Twig;

use DateTimeInterface;
use IntlDateFormatter;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class DateExtension extends AbstractExtension
{
    private RequestStack $requestStack;

    public function __construct(RequestStack $requestStack)
    {
        $this->requestStack = $requestStack;
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('format_date', [$this, 'formatDate']),
            new TwigFilter('format_datetime', [$this, 'formatDateTime']),
            new TwigFilter('format_date_iso', [$this, 'formatDateIso']),
            new TwigFilter('format_date_intl', [$this, 'formatDateIntl']),
            new TwigFilter('format_datetime_intl', [$this, 'formatDateTimeIntl']),
            new TwigFilter('format_timestamp', [$this, 'formatTimeStamp']),
        ];
    }

    public function formatDate($date): string
    {
        if (!$date instanceof DateTimeInterface) {
            return '';
        }

        $locale = $this->getLocale();

        if ($locale === 'en') {
            return $date->format('m/d/Y');
        }

        // Default to German format
        return $date->format('d.m.Y');
    }

    public function formatDateTime($date): string
    {
        if (!$date instanceof DateTimeInterface) {
            return '';
        }

        $locale = $this->getLocale();

        if ($locale === 'en') {
            return $date->format('m/d/Y H:i');
        }

        // Default to German format
        return $date->format('d.m.Y H:i');
    }

    public function formatDateIso($date): string
    {
        if (!$date instanceof DateTimeInterface) {
            return '';
        }

        // Return ISO format that JavaScript can parse correctly
        return $date->format('Y-m-d');
    }

    public function formatDateIntl($date): string
    {
        if (!$date instanceof DateTimeInterface) {
            return '';
        }

        $locale = $this->getLocale();
        $formatter = new IntlDateFormatter(
            $locale,
            IntlDateFormatter::SHORT,
            IntlDateFormatter::NONE
        );

        return $formatter->format($date);
    }

    public function formatDateTimeIntl($date): string
    {
        if (!$date instanceof DateTimeInterface) {
            return '';
        }

        $locale = $this->getLocale();
        $formatter = new IntlDateFormatter(
            $locale,
            IntlDateFormatter::SHORT,
            IntlDateFormatter::SHORT
        );

        return $formatter->format($date);
    }

    public function formatTimeStamp($date): string
    {
        if (!$date instanceof DateTimeInterface) {
            return '';
        }

        return (string) $date->getTimestamp();
    }

    private function getLocale(): string
    {
        $request = $this->requestStack->getCurrentRequest();
        if (!$request) {
            return 'de'; // Default to German
        }

        return $request->getLocale();
    }
}
