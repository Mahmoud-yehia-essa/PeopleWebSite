<?php

namespace App\Console\Commands;

use App\Models\GroupSite;
use App\Models\GroupSubject;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class SeedGlobalPalestineGroupCommand extends Command
{
    protected $signature = 'wiselook:seed-palestine-group';

    protected $description = 'Create the Global Gathering for Palestine user, open group, and 900 multi-year Palestine & Gaza discussion topics (2017-2026)';

    public function handle(): int
    {
        $datasetPath = database_path('data/global_palestine_topics.json');

        if (!is_file($datasetPath)) {
            $this->error("Topics dataset file not found: {$datasetPath}");
            return Command::FAILURE;
        }

        $topics = json_decode((string) file_get_contents($datasetPath), true);

        if (!is_array($topics) || empty($topics)) {
            $this->error("Failed to decode topics dataset: {$datasetPath}");
            return Command::FAILURE;
        }

        $email = 'global.palestine@wiselook.org';
        $passwordHash = Hash::make('WiseLook@Palestine2026!');

        // 1. إنشاء أو جلب المستخدم الرسمي للمجموعة: التجمع العالمي لفلسطين
        $user = User::where('email', $email)->first();

        if (!$user) {
            $userData = [
                'email'           => $email,
                'password'        => $passwordHash,
                'password_hash'   => $passwordHash,
                'first_name'      => 'التجمع العالمي',
                'last_name'       => 'لفلسطين',
                'profile_picture' => 'palestine_gathering_avatar.jpg',
                'bio'             => 'منصة فكرية وثقافية وحقوقية تعنى بالقضية الفلسطينية وتوثيق الوعي والتضامن الإنساني والحوار الهادف حول حقوق الشعب الفلسطيني وتراثه على مر السنوات.',
                'post_count'      => 0,
                'friend_count'    => 0,
                'is_active'       => 1,
                'status'          => 1,
                'is_verified'     => 1,
                'created_at'      => '2017-01-10 10:00:00',
                'updated_at'      => '2017-01-10 10:00:00',
            ];

            if (Schema::hasColumn('users', 'role')) {
                $userData['role'] = 'user';
            }
            if (Schema::hasColumn('users', 'provider')) {
                $userData['provider'] = 'normal';
            }
            if (Schema::hasColumn('users', 'points')) {
                $userData['points'] = 150;
            }

            $userId = DB::table('users')->insertGetId($userData);
            $user = User::find($userId);
            $this->info("Created user: التجمع العالمي لفلسطين (ID: {$userId})");
        } else {
            $this->info("Using existing user: التجمع العالمي لفلسطين (ID: {$user->id})");
        }

        // 2. إنشاء أو جلب المجموعة العامة: التجمع العالمي لفلسطين
        $groupTitle = 'التجمع العالمي لفلسطين';
        $group = GroupSite::where('title', $groupTitle)->first();

        if (!$group) {
            $groupData = [
                'title'         => $groupTitle,
                'description'   => "مساحة حرة وعامة تجمع المفكرين والمثقفين والمهتمين بالقضية الفلسطينية من مختلف أنحاء العالم، لتوثيق التاريخ والتراث الفلسطيني، ومناقشة الأبعاد الإنسانية والحقوقية والثقافية بأسلوب رصين وواعٍ يفتح باب الحوار البنّاء والمبادرات المستدامة.\n\nالمجموعة مفتوحة للجميع للمشاركة بآرائهم ومقالاتهم وتجاربهم الداعمة للوعي والعدالة.",
                'image_path'    => 'palestine_gathering_cover.jpg',
                'status'        => 'open',
                'invite_code'   => null,
                'admin_user_id' => $user->id,
                'created_at'    => '2017-01-10 12:00:00',
                'updated_at'    => '2026-12-10 18:00:00',
            ];

            if (Schema::hasColumn('group_sites', 'logo_path')) {
                $groupData['logo_path'] = 'palestine_gathering_logo.jpg';
            }
            if (Schema::hasColumn('group_sites', 'is_pinned')) {
                $groupData['is_pinned'] = 0;
            }
            if (Schema::hasColumn('group_sites', 'pin_order')) {
                $groupData['pin_order'] = 0;
            }

            $groupId = DB::table('group_sites')->insertGetId($groupData);
            $group = GroupSite::find($groupId);
            $this->info("Created open group: {$groupTitle} (ID: {$groupId})");
        } else {
            $this->info("Using existing group: {$groupTitle} (ID: {$group->id})");
        }

        // 3. تسجيل المشرف كعضو في المجموعة
        $alreadyMember = DB::table('group_site_users')
            ->where('group_site_id', $group->id)
            ->where('user_id', $user->id)
            ->exists();

        if (!$alreadyMember) {
            DB::table('group_site_users')->insert([
                'group_site_id' => $group->id,
                'user_id'       => $user->id,
                'created_at'    => '2017-01-10 12:00:00',
                'updated_at'    => '2017-01-10 12:00:00',
            ]);
        }

        // 4. إدراج المواضيع المتنوعة (300 موضوع موزعة على 2017-2026) مع منع التكرار
        $hasPinning = Schema::hasColumn('group_subjects', 'is_pinned');
        $existingTitles = DB::table('group_subjects')
            ->where('group_site_id', $group->id)
            ->pluck('title')
            ->flip()
            ->all();

        $insertedCount = 0;
        $skippedCount = 0;

        $this->output->progressStart(count($topics));

        foreach ($topics as $topic) {
            $title = trim((string) ($topic['title'] ?? ''));

            if ($title === '' || isset($existingTitles[$title])) {
                $skippedCount++;
                $this->output->progressAdvance();
                continue;
            }

            $isPinned = !empty($topic['is_pinned']) ? 1 : 0;
            $createdAt = (string) ($topic['created_at'] ?? now()->format('Y-m-d H:i:s'));

            $row = [
                'user_id'         => $user->id,
                'group_site_id'   => $group->id,
                'title'           => $title,
                'description'     => (string) ($topic['description'] ?? ''),
                'likes'           => 0,
                'dislikes'        => 0,
                'attachment_type' => $topic['attachment_type'] ?? null,
                'attachment_path' => $topic['attachment_path'] ?? null,
                'created_at'      => $createdAt,
                'updated_at'      => $createdAt,
            ];

            if ($hasPinning) {
                $row['is_pinned'] = $isPinned;
                $row['pin_order'] = $isPinned ? 1 : 0;
                $row['pinned_at'] = $isPinned ? $createdAt : null;
            }

            $subjectId = DB::table('group_subjects')->insertGetId($row);
            $subjectModel = GroupSubject::find($subjectId);
            if ($subjectModel) {
                $subjectModel->syncHashtags();
            }

            $existingTitles[$title] = true;
            $insertedCount++;
            $this->output->progressAdvance();
        }

        $this->output->progressFinish();

        $totalInGroup = DB::table('group_subjects')
            ->where('group_site_id', $group->id)
            ->count();

        $groupUrl = rtrim(config('app.url', 'https://wiselook.org'), '/') . '/groups/' . $group->id;

        $this->info("Inserted {$insertedCount} new topics (skipped {$skippedCount} existing). Total topics in group: {$totalInGroup}.");
        $this->info("Group URL: {$groupUrl}");

        return Command::SUCCESS;
    }
}
