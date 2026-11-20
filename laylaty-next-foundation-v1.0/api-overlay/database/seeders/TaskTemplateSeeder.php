<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TaskTemplateSeeder extends Seeder
{
    public function run(): void
    {
        // Seed only on an isolated development DB after explicit approval.
        $activities = DB::table('activities')->pluck('id', 'slug');
        $rows = [
            ['wedding', 'تحديد الميزانية وتاريخ الزفاف', null, 200],
            ['wedding', 'حجز قاعة المناسبة', 'halls', 180],
            ['wedding', 'اختيار المصور', 'photography', 120],
            ['wedding', 'حجز الكوش والديكور', 'decor', 100],
            ['wedding', 'اختيار الورود', 'flowers', 80],
            ['wedding', 'حجز خدمات التجميل', 'women-salons', 70],
            ['wedding', 'تنسيق الضيافة', 'hospitality', 60],
            ['wedding', 'طلب الدعوات', 'printing', 45],
            ['wedding', 'طلب الكيك والحلويات', 'cakes', 30],
            ['wedding', 'تأكيد جميع مواعيد مقدمي الخدمات', null, 7],
            ['engagement', 'تحديد موعد وموقع الخطوبة', null, 90],
            ['engagement', 'تنسيق المكان والديكور', 'decor', 65],
            ['engagement', 'حجز التصوير', 'photography', 45],
            ['engagement', 'طلب الحلويات', 'cakes', 21],
            ['graduation', 'تحديد موعد حفل التخرج', null, 70],
            ['graduation', 'حجز قاعة أو موقع الحفل', 'halls', 60],
            ['graduation', 'طلب الضيافة', 'hospitality', 35],
            ['graduation', 'ترتيب التصوير', 'photography', 20],
            ['birthday', 'تحديد موعد ومكان عيد الميلاد', null, 55],
            ['birthday', 'حجز الديكور', 'decor', 35],
            ['birthday', 'طلب الكيك', 'cakes', 21],
            ['birthday', 'تجهيز توزيعات الضيوف', 'gifts', 12],
        ];
        foreach ($rows as $index => [$eventType, $title, $slug, $days]) {
            DB::table('task_templates')->updateOrInsert(
                ['event_type' => $eventType, 'title' => $title],
                ['activity_id' => $slug ? ($activities[$slug] ?? null) : null,
                 'recommended_days_before' => $days, 'sort_order' => $index + 1, 'active' => true]
            );
        }
    }
}
