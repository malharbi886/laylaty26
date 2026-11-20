<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class ActivitySeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['halls','قاعات وقصور الأفراح','hall'],
            ['planners','تنظيم وتنسيق المناسبات','service'],
            ['decor','الكوش والديكور','service'],
            ['flowers','الورود','product'],
            ['photography','التصوير والفيديو','service'],
            ['dresses','فساتين الزفاف والسهرات','rental'],
            ['makeup','المكياج والتجميل','service'],
            ['cakes','الحلويات والكيك','product'],
            ['hospitality','الضيافة والقهوة','service'],
            ['catering','البوفيهات والطعام','service'],
            ['gifts','توزيعات وهدايا المناسبات','product'],
            ['printing','الدعوات والطباعة','product'],
            ['party-rentals','تأجير مستلزمات الحفلات','rental'],
            ['audio-lighting','الصوتيات والإضاءة','rental'],
            ['entertainment','الترفيه والزفات','service'],
            ['transport','سيارات الزفاف والنقل','booking'],
            ['women-salons','صالونات التجميل النسائية','service'],
            ['men-barbers','صالونات الحلاقة الرجالية','service'],
        ];
        foreach ($rows as [$slug, $nameAr, $kind]) {
            DB::table('activities')->updateOrInsert(['slug' => $slug], ['name_ar' => $nameAr, 'kind' => $kind]);
        }
    }
}
