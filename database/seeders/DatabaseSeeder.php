<?php
 
namespace Database\Seeders;
 
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\{Skill, Badge, User, XpReward};
 
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ── Skills ──────────────────────────────────────────────────────────
        $skills = [
            ['name'=>'UI/UX Design',        'category'=>'Desain',      'icon'=>'palette'],
            ['name'=>'Graphic Design',       'category'=>'Desain',      'icon'=>'brush'],
            ['name'=>'Video Editing',        'category'=>'Multimedia',  'icon'=>'video'],
            ['name'=>'Photography',          'category'=>'Multimedia',  'icon'=>'camera'],
            ['name'=>'React.js',             'category'=>'Programming', 'icon'=>'code'],
            ['name'=>'Vue.js',               'category'=>'Programming', 'icon'=>'code'],
            ['name'=>'Laravel',              'category'=>'Programming', 'icon'=>'code'],
            ['name'=>'Python',               'category'=>'Programming', 'icon'=>'code'],
            ['name'=>'Data Analysis',        'category'=>'Data',        'icon'=>'chart-bar'],
            ['name'=>'Machine Learning',     'category'=>'Data',        'icon'=>'cpu'],
            ['name'=>'Digital Marketing',    'category'=>'Marketing',   'icon'=>'megaphone'],
            ['name'=>'Content Writing',      'category'=>'Marketing',   'icon'=>'pencil'],
            ['name'=>'SEO',                  'category'=>'Marketing',   'icon'=>'search'],
            ['name'=>'Public Speaking',      'category'=>'Soft Skill',  'icon'=>'mic'],
            ['name'=>'English',              'category'=>'Bahasa',      'icon'=>'globe'],
            ['name'=>'Mandarin',             'category'=>'Bahasa',      'icon'=>'globe'],
            ['name'=>'Networking',           'category'=>'IT',          'icon'=>'server'],
            ['name'=>'Cybersecurity',        'category'=>'IT',          'icon'=>'shield'],
            ['name'=>'Music Production',     'category'=>'Musik',       'icon'=>'music'],
            ['name'=>'Illustration',         'category'=>'Desain',      'icon'=>'brush'],
            ['name'=>'Mobile Dev Flutter',   'category'=>'Programming', 'icon'=>'device-mobile'],
            ['name'=>'Copywriting',          'category'=>'Marketing',   'icon'=>'pencil'],
            ['name'=>'3D Modeling',          'category'=>'Desain',      'icon'=>'cube'],
            ['name'=>'Animation',            'category'=>'Multimedia',  'icon'=>'film'],
            ['name'=>'Business Analysis',    'category'=>'Bisnis',      'icon'=>'briefcase'],
        ];
 
        foreach ($skills as $s) {
            // Cek berdasarkan name — tidak akan error duplicate
            Skill::firstOrCreate(['name' => $s['name']], $s);
        }
 
        // ── Badges ──────────────────────────────────────────────────────────
        $badges = [
            [
                'slug'              => 'starter',
                'name'              => 'Pemula Ilmu',
                'description'       => 'Bergabung dengan SkillVia dan mulai perjalanan belajar.',
                'icon'              => 'star',
                'requirement_type'  => 'xp',
                'requirement_value' => 0,
                'xp_reward'         => 10,
            ],
            [
                'slug'              => 'first-session',
                'name'              => 'Tutor Pertama',
                'description'       => 'Menyelesaikan exchange pertama dan mendapat sertifikat pertama.',
                'icon'              => 'book',
                'requirement_type'  => 'sessions',
                'requirement_value' => 1,
                'xp_reward'         => 50,
            ],
            [
                'slug'              => 'explorer',
                'name'              => 'Penjelajah',
                'description'       => 'Mencapai 100 XP dari aktif belajar dan mengajar.',
                'icon'              => 'compass',
                'requirement_type'  => 'xp',
                'requirement_value' => 100,
                'xp_reward'         => 25,
            ],
            [
                'slug'              => 'scholar',
                'name'              => 'Cendekia',
                'description'       => 'Mencapai 500 XP — kamu sudah menjadi pelajar aktif di SkillVia.',
                'icon'              => 'academic',
                'requirement_type'  => 'xp',
                'requirement_value' => 500,
                'xp_reward'         => 100,
            ],
            [
                'slug'              => 'master',
                'name'              => 'Maestro Ilmu',
                'description'       => 'Menyelesaikan 10 exchange ilmu — kamu adalah maestro komunitas!',
                'icon'              => 'trophy',
                'requirement_type'  => 'sessions',
                'requirement_value' => 10,
                'xp_reward'         => 200,
            ],
        ];
 
        foreach ($badges as $b) {
            // Cek berdasarkan slug — tidak akan error duplicate
            Badge::firstOrCreate(['slug' => $b['slug']], $b);
        }
 
        // ── XP Rewards ──────────────────────────────────────────────────────
        $rewards = [
            ['title'=>'Voucher GrabFood 20rb',  'description'=>'Voucher GrabFood Rp20.000. Berlaku 30 hari.', 'icon'=>'🍔','xp_cost'=>200,'voucher_type'=>'food',         'stock'=>50],
            ['title'=>'Voucher GoFood 25rb',     'description'=>'Voucher GoFood Rp25.000. Berlaku 30 hari.',  'icon'=>'🛵','xp_cost'=>250,'voucher_type'=>'food',         'stock'=>50],
            ['title'=>'Voucher GrabBike 15rb',   'description'=>'Voucher GrabBike Rp15.000.',                 'icon'=>'🚗','xp_cost'=>150,'voucher_type'=>'transport',    'stock'=>100],
            ['title'=>'Netflix 1 Bulan',         'description'=>'Akses Netflix Premium 1 bulan.',             'icon'=>'🎬','xp_cost'=>500,'voucher_type'=>'entertainment','stock'=>20],
            ['title'=>'Spotify 1 Bulan',         'description'=>'Akses Spotify Premium 1 bulan.',             'icon'=>'🎵','xp_cost'=>350,'voucher_type'=>'entertainment','stock'=>30],
            ['title'=>'Voucher Tokopedia 50rb',  'description'=>'Voucher Tokopedia Rp50.000.',                'icon'=>'🛍️','xp_cost'=>500,'voucher_type'=>'other',        'stock'=>30],
            ['title'=>'Pulsa 10rb',              'description'=>'Pulsa Rp10.000 semua operator.',             'icon'=>'📱','xp_cost'=>100,'voucher_type'=>'other',        'stock'=>200],
            ['title'=>'Voucher Indomaret 25rb',  'description'=>'Belanja Indomaret Rp25.000.',                'icon'=>'🏪','xp_cost'=>250,'voucher_type'=>'food',         'stock'=>100],
        ];
 
        foreach ($rewards as $r) {
            // Cek berdasarkan title — tidak akan error duplicate
            XpReward::firstOrCreate(
                ['title' => $r['title']],
                array_merge($r, ['is_active' => true])
            );
        }
 
        // ── Admin User ───────────────────────────────────────────────────────
        // Hanya buat jika belum ada
        if (!User::where('email', 'admin@skillvia.com')->exists()) {
            User::create([
                'name'        => 'Admin SkillVia',
                'email'       => 'admin@skillvia.com',
                'password'    => Hash::make('admin123456'),
                'institution' => 'SkillVia Team',
                'location'    => 'Pangkal Pinang, Indonesia',
                'is_admin'    => true,
                'status'      => 'active',
                'xp_points'   => 9999,
            ]);
        }
    }
}