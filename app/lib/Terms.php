<?php
declare(strict_types=1);

/**
 * Site wording for the two site modes.
 *
 *   bidding     — Online Property Bidding (the original wording; nothing is changed)
 *   asset_sale  — Acquired Assets for Sale: bids become offers, bidders become buyers, awards become
 *                 acceptances/sales, etc.
 *
 * In asset-sale mode the finished HTML of every page, every email and every in-app notification passes
 * through Terms::html()/Terms::text(). Only visible text and a few text attributes (placeholder, title,
 * aria-label, alt, data-confirm) are changed; URLs, form values, scripts, styles, textareas, reference
 * numbers such as BID-20261203-ABC123 and anything between <!--noterms--> and <!--/noterms--> are left alone.
 * The database and audit trail keep their technical names.
 */
final class Terms
{
    /** Phrase => replacement (lower case; case of the original is preserved). Longest phrases win. */
    private const PHRASES = [
        'cityland online property bidding system' => 'Cityland Acquired Asset Sale System',
        'cityland online property bidding' => 'Cityland Acquired Assets for Sale',
        'bidding for this property has officially closed' => 'the offer period for this property has officially ended',
        'online property bidding system' => 'acquired asset sale system',
        'online property bidding' => 'acquired assets for sale',
        'cityland bidding admin' => 'Cityland Asset Sales Admin',
        'cityland bidding' => 'Cityland Asset Sales',
        'property bidding' => 'asset sale',
        'bidding terms and conditions' => 'terms and conditions of sale',
        'general bidding terms' => 'general terms of sale',
        'bidding terms' => 'terms of sale',
        'bidding rules for this property' => 'how to buy this property',
        'the bidding rules above' => 'the sale rules above',
        'bidding rules' => 'sale rules',
        'bid rules' => 'sale rules',
        'how bidding works' => 'how to buy',
        'bidding requirements' => 'requirements to make an offer',
        'request to join this bidding event' => 'request to make an offer on this property',
        'register to bid' => 'register to make an offer',
        'register and bid' => 'register and make an offer',
        'eligible to bid' => 'eligible to make an offer',
        'submit revised bid' => 'submit revised offer',
        'submit bid' => 'submit offer',
        'submit a bid' => 'make an offer',
        'place a bid' => 'make an offer',
        'place bids' => 'make offers',
        'bid now' => 'make an offer',
        'before bidding' => 'before making an offer',
        'before they bid' => 'before they make an offer',
        'at the moment of bidding' => 'when the offer was made',
        'time of bidding' => 'time of the offer',
        'starting / minimum bid price' => 'selling price',
        'starting / minimum bid' => 'selling price',
        'does not award the property' => 'does not sell the property',
        'automatically award' => 'automatically sell',
        'starting price' => 'selling price',
        'minimum bid price' => 'minimum offer',
        'minimum bid increment' => 'minimum offer increment',
        'minimum bid' => 'minimum offer',
        'bid increment' => 'offer increment',
        'current highest bid' => 'current highest offer',
        'highest bid' => 'highest offer',
        'bid opening' => 'offers open',
        'bid closing' => 'offers accepted until',
        'bidding status' => 'sale status',
        'bidding closes in' => 'offers close in',
        'bidding opens in' => 'offers open in',
        'bidding schedule' => 'offer period',
        'bidding period' => 'offer period',
        'bidding events' => 'sales',
        'bidding event' => 'sale',
        'this bidding event' => 'this sale',
        'bidding is not open' => 'offers are not being accepted',
        'bidding has officially closed' => 'the offer period has officially ended',
        'bidding closed' => 'offer period ended',
        'bidding cancelled' => 'sale cancelled',
        'bidding extended' => 'offer period extended',
        'bidding opened' => 'offers opened',
        'bidding result' => 'result of your offer',
        'bidding page' => 'property page',
        'bidding team' => 'sales team',
        'bidding administrator' => 'sales administrator',
        'bidding admin' => 'sales admin',
        'bidding history' => 'offer history',
        'bidding record' => 'offer record',
        'open for bidding' => 'open for offers',
        'future bidding events' => 'future sales',
        'a bid security deposit' => 'an offer deposit',
        'bid security deposit' => 'offer deposit',
        'a bid security' => 'an offer deposit',
        'bid security' => 'offer deposit',
        'a winning bidder' => 'an approved buyer',
        'the winning bidder' => 'the approved buyer',
        'winning bidder' => 'approved buyer',
        'winning bid' => 'accepted offer',
        'a bid' => 'an offer',
        'a bidder' => 'a buyer',
        'notice of award' => 'notice of acceptance',
        'award approval' => 'sale approval',
        'award conditions' => 'conditions of sale',
        'awarded to another bidder' => 'sold to another buyer',
        'not awarded' => 'offer not accepted',
        'awarded' => 'sold',
        'an award' => 'an acceptance',
        'awards' => 'sale approvals',
        'award' => 'acceptance',
        'under evaluation' => 'under review',
        'auctions' => 'sales',
        'auction' => 'sale',
        'bidders' => 'buyers',
        'bidder' => 'buyer',
        'bidding' => 'sale',
        'bids' => 'offers',
        'bid' => 'offer',
    ];

    private static ?string $regex = null;
    private static ?bool $mode = null;

    public static function assetMode(): bool
    {
        if (self::$mode === null) {
            try {
                self::$mode = Settings::get('site_mode', 'bidding') === 'asset_sale';
            } catch (Throwable) {
                self::$mode = false;
            }
        }
        return self::$mode;
    }

    /** Forget the cached mode (after the setting changes). */
    public static function reset(): void
    {
        self::$mode = null;
    }

    /** Translate plain text (no HTML) to the current mode's wording. */
    public static function text(string $s): string
    {
        if (!self::assetMode() || $s === '' || stripos($s, 'bid') === false && stripos($s, 'award') === false
            && stripos($s, 'auction') === false && stripos($s, 'evaluation') === false && stripos($s, 'starting') === false) {
            return $s;
        }
        return self::convert($s);
    }

    /** Translate the visible text of an HTML document or fragment. */
    public static function html(string $html): string
    {
        if (!self::assetMode() || $html === '') {
            return $html;
        }
        $parts = preg_split('/(<!--.*?-->|<[^>]*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        $raw = null;      // inside <script>, <style> or <textarea>
        $skip = false;    // inside <!--noterms--> … <!--/noterms-->
        foreach ($parts as $i => $part) {
            if ($part === '') {
                continue;
            }
            if ($part[0] === '<') {
                if ($part === '<!--noterms-->') {
                    $skip = true;
                } elseif ($part === '<!--/noterms-->') {
                    $skip = false;
                } elseif ($raw !== null) {
                    if (preg_match('#^</' . $raw . '\b#i', $part)) {
                        $raw = null;
                    }
                } elseif (preg_match('#^<(script|style)\b#i', $part, $m)) {
                    $raw = strtolower($m[1]);
                } elseif (!$skip && !str_starts_with($part, '<!--')) {
                    if (preg_match('#^<textarea\b#i', $part)) {
                        $raw = 'textarea';
                    }
                    $parts[$i] = preg_replace_callback('/\b(placeholder|title|aria-label|alt|data-confirm)="([^"]*)"/i',
                        static fn(array $a) => $a[1] . '="' . self::text($a[2]) . '"', $part) ?? $part;
                }
                continue;
            }
            if ($raw === null && !$skip) {
                $parts[$i] = self::text($part);
            }
        }
        return implode('', $parts);
    }

    /** Start translating everything this page prints (called by the page header). */
    public static function bufferPage(): void
    {
        static $started = false;
        if (!$started && self::assetMode()) {
            $started = true;
            ob_start(static fn(string $buf) => self::html($buf));
        }
    }

    private static function convert(string $s): string
    {
        if (self::$regex === null) {
            $keys = array_keys(self::PHRASES);
            usort($keys, static fn($a, $b) => strlen($b) <=> strlen($a));
            $alts = implode('|', array_map(static fn($k) => str_replace(['\ ', ' '], '\s+', preg_quote($k, '/')), $keys));
            // Whole words only; never inside URLs, e-mail addresses, file names or references such as BID-2026….
            self::$regex = '/(?<![\w.\/@&#-])(' . $alts . ')(?![\w\/@-]|\.[A-Za-z0-9])/iu';
        }
        return preg_replace_callback(self::$regex, static function (array $m): string {
            $orig = $m[1];
            $key = strtolower(preg_replace('/\s+/', ' ', $orig) ?? $orig);
            $rep = self::PHRASES[$key] ?? $orig;
            if ($orig === strtoupper($orig) && preg_match('/[A-Z]{2}/', $orig)) {
                return strtoupper($rep);
            }
            if (preg_match('/^\p{Lu}/u', $orig)) {
                // Title Case if every word of the original starts with a capital, else capitalise the first letter.
                $words = preg_split('/\s+/', $orig) ?: [];
                $title = count($words) > 1 && count(array_filter($words, static fn($w) => preg_match('/^[\p{Lu}\/]/u', $w))) === count($words);
                return $title ? self::titleCase($rep) : (preg_match('/^\p{Lu}/u', $rep) ? $rep : ucfirst($rep));
            }
            return $rep;
        }, $s) ?? $s;
    }

    private static function titleCase(string $s): string
    {
        $small = ['a', 'an', 'and', 'as', 'at', 'for', 'in', 'of', 'on', 'or', 'the', 'to'];
        $words = explode(' ', $s);
        foreach ($words as $i => $w) {
            $words[$i] = ($i > 0 && in_array(strtolower($w), $small, true)) ? strtolower($w) : ucfirst($w);
        }
        return implode(' ', $words);
    }

    // ------------------------------------------------------------------ mode-specific labels
    /** Status labels that read naturally in asset-sale mode (null = use the default label). */
    public static function statusLabel(string $status): ?string
    {
        if (!self::assetMode()) {
            return null;
        }
        return [
            'upcoming' => 'Coming Soon', 'open' => 'Available', 'closed' => 'Offer Period Ended',
            'under_evaluation' => 'Under Review', 'awarded' => 'Sold', 'cancelled' => 'Withdrawn from Sale',
            'winning' => 'Approved Buyer', 'backup' => 'Backup Buyer', 'not_awarded' => 'Offer Not Accepted',
            'initial' => 'Offer', 'revision' => 'Revised Offer', 'withdrawal' => 'Withdrawn',
            'reserved' => 'Reserved',
        ][$status] ?? null;
    }

    public const SALE_METHODS = [
        'sealed' => 'Sealed offers',
        'negotiated' => 'Negotiated sale',
        'fcfs' => 'First come, first served',
    ];

    public const SALE_METHOD_HELP = [
        'sealed' => 'Offers are collected until the end of the offer period. The best qualified offer is then accepted after review and approval.',
        'negotiated' => 'Offers are accepted at any time during the offer period. Each offer is reviewed and may be accepted, declined or answered with a counter-offer.',
        'fcfs' => 'The first qualified buyer to offer at least the selling price reserves the property. The sale is completed after review and approval.',
    ];

    public const PAYMENT_TERMS = [
        'cash' => 'Spot cash',
        'installment' => 'Installment',
        'bank' => 'Bank financing',
    ];

    /** Payment terms allowed on a property (list of keys). */
    public static function allowedTerms(array $p): array
    {
        $t = array_values(array_intersect(array_keys(self::PAYMENT_TERMS), explode(',', (string) ($p['payment_terms'] ?? 'cash'))));
        return $t ?: ['cash'];
    }

    /** One-line description of the payment term on an offer, e.g. "Installment — 20% down, 24 months". */
    public static function describeTerm(array $bid): string
    {
        $t = $bid['payment_term'] ?? null;
        if (!$t) {
            return '—';
        }
        $s = self::PAYMENT_TERMS[$t] ?? $t;
        if ($t !== 'cash' && $bid['down_payment_pct'] !== null) {
            $s .= ' — ' . rtrim(rtrim(number_format((float) $bid['down_payment_pct'], 2), '0'), '.') . '% down';
        }
        if ($t === 'installment' && $bid['installment_months']) {
            $s .= ', ' . (int) $bid['installment_months'] . ' months';
        }
        return $s;
    }
}
