<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DocumentReviewReminderSettings
{
    private static $cached = null;

    public static function current()
    {
        if (self::$cached !== null) return self::$cached;

        $settings = self::defaults();
        if (Schema::connection('mysql3')->hasTable('document_review_reminder_settings')) {
            $row = DB::connection('mysql3')->table('document_review_reminder_settings')->where('id', 1)->first();
            if ($row) {
                $settings = self::normalize([
                    'review_years' => $row->REVIEW_YEARS,
                    'reminder_count' => $row->REMINDER_COUNT,
                    'reminder_window_days' => $row->REMINDER_WINDOW_DAYS,
                ]);
            }
        }

        self::$cached = $settings;
        return self::$cached;
    }

    public static function defaults()
    {
        return ['review_years' => 1, 'reminder_count' => 3, 'reminder_window_days' => 14];
    }

    public static function normalize(array $values)
    {
        $defaults = self::defaults();
        return [
            'review_years' => isset($values['review_years']) ? (int) $values['review_years'] : $defaults['review_years'],
            'reminder_count' => isset($values['reminder_count']) ? (int) $values['reminder_count'] : $defaults['reminder_count'],
            'reminder_window_days' => isset($values['reminder_window_days']) ? (int) $values['reminder_window_days'] : $defaults['reminder_window_days'],
        ];
    }

    public static function save(array $values)
    {
        $settings = self::normalize($values);
        DB::connection('mysql3')->table('document_review_reminder_settings')->updateOrInsert(
            ['id' => 1],
            [
                'REVIEW_YEARS' => $settings['review_years'],
                'REMINDER_COUNT' => $settings['reminder_count'],
                'REMINDER_WINDOW_DAYS' => $settings['reminder_window_days'],
                'updated_at' => date('Y-m-d H:i:s'),
            ]
        );
        self::$cached = $settings;
        return $settings;
    }
}
