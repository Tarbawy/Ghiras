<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\Audit;
use App\Support\Sql as DB;
use RuntimeException;

/**
 * Pemulihan mata melalui tugasan: potongan → tugasan yang berkait dengan kesilapan → renungan anak → pengesahan → GP dikembalikan.
 *
 * Prinsip:
 *  - GP kembali seperti asal sahaja; tiada XP atau GP tambahan, supaya kesilapan tidak menjadi cara mengumpul mata.
 *  - Tarikh cadangan tidak membawa hukuman jika terlepas.
 *  - Cadangan tugasan tidak menggunakan solat atau bacaan al-Quran sebagai hukuman.
 */
final class Recovery
{
    public const OPEN = ['assigned', 'submitted', 'returned'];

    /** Langkah renungan anak: kod => [ikon, soalan, contoh] */
    public const QUESTIONS = [
        'apa' => ['🪞', 'Apa yang telah berlaku?', 'Ceritakan dengan jujur…'],
        'siapa' => ['💗', 'Siapa yang terkesan, dan bagaimana perasaan mereka?', 'cth. Adik sedih kerana…'],
        'baiki' => ['🔧', 'Apa yang telah saya lakukan untuk membetulkannya?', 'cth. Saya meminta maaf dan…'],
        'azam' => ['🌱', 'Apa yang akan saya lakukan lain kali?', 'cth. Apabila saya marah, saya akan…'],
    ];

    /** Cadangan tugasan mengikut jenis; ibu bapa boleh menaip sendiri. */
    public const IDEAS = [
        '🤝 Minta maaf dan berbaik' => [
            'Minta maaf dengan jujur dan sebut kesilapan yang telah dilakukan',
            'Tulis atau lukis kad maaf untuk orang yang terkesan',
            'Lakukan satu kebaikan untuk adik-beradik yang terkesan',
        ],
        '🔧 Baiki dan ganti' => [
            'Siapkan tugasan yang tertinggal',
            'Kemas atau baiki semula apa yang telah dirosakkan',
            'Pulangkan atau gantikan barang yang diambil atau dirosakkan',
        ],
        '🏡 Khidmat kepada keluarga' => [
            'Bantu ayah atau ibu di rumah selama 15 minit',
            'Bantu adik-beradik menyiapkan satu tugas mereka',
        ],
        '📖 Belajar dan rancang' => [
            'Senaraikan tiga ayat yang baik untuk menggantikan kata-kata kasar, dan amalkan hari ini',
            'Buat jadual penggunaan telefon bersama ayah atau ibu',
            'Baca atau dengar satu kisah tentang akhlak ini dan ceritakan semula',
        ],
        '💡 Pilihan anak' => [
            'Cadangkan sendiri cara membetulkan keadaan, kemudian laksanakannya',
        ],
    ];

    /** Keadaan → [label, ikon, kelas cip] */
    public const STATES = [
        'none' => ['Belum ada tugasan', '💬', ''],
        'assigned' => ['Tugasan diberi', '🔧', 'g-chip-gold'],
        'submitted' => ['Menunggu semakan', '⏳', 'g-chip-gold'],
        'returned' => ['Perlu dibaiki lagi', '↩️', 'g-chip-fire'],
        'done' => ['Dipulihkan', '✅', 'g-chip-emerald'],
        'cancelled' => ['Potongan dibatalkan', '➖', ''],
    ];

    private const SELECT = "SELECT t.id AS tx_id, t.child_id, t.gp, t.reason, t.created_at AS deducted_at, u.name AS child, u.avatar, g.name AS giver,
            r.id, r.task, r.guidance, r.due_on, r.needs_reflection, r.reflection, r.submitted_at, r.parent_comment, r.reviewed_at,
            CASE WHEN r.id IS NOT NULL THEN r.status
                 WHEN EXISTS (SELECT 1 FROM point_transactions b WHERE b.child_id = t.child_id AND b.ref_key = CONCAT('restore:', t.id)) THEN 'done'
                 ELSE 'none' END AS state
        FROM point_transactions t
        JOIN users u ON u.id = t.child_id
        LEFT JOIN users g ON g.id = t.created_by
        LEFT JOIN recoveries r ON r.transaction_id = t.id
        WHERE t.source = 'deduction' AND t.family_id = ?";

    private static function decode(?array $r): ?array
    {
        if ($r) {
            $r['reflection'] = $r['reflection'] ? (json_decode($r['reflection'], true) ?: []) : [];
        }
        return $r;
    }

    // ================== Bacaan ==================

    public static function find(int $familyId, int $txId, ?int $childId = null): ?array
    {
        return self::decode(DB::one(self::SELECT . ' AND t.id = ?' . ($childId ? ' AND t.child_id = ?' : ''),
            array_merge([$familyId, $txId], $childId ? [$childId] : [])));
    }

    /** @return array<int,array> potongan terkini dahulu, termasuk yang tidak mengurangkan GP kerana baki 0 */
    public static function forChild(int $familyId, int $childId, int $limit = 50): array
    {
        return array_map(self::decode(...), DB::all(self::SELECT . " AND t.child_id = ? ORDER BY t.id DESC LIMIT $limit", [$familyId, $childId]));
    }

    /** Perkara yang perlu dilihat anak di skrin Utama: tugasan terbuka, potongan 7 hari terakhir dan pemulihan yang baru disahkan. */
    public static function noticesFor(int $familyId, int $childId): array
    {
        $week = date('Y-m-d H:i:s', strtotime('-7 days'));
        $day = date('Y-m-d H:i:s', strtotime('-1 day'));
        return array_values(array_filter(self::forChild($familyId, $childId), fn ($r) => match ($r['state']) {
            'none' => $r['deducted_at'] >= $week,
            'done' => $r['reviewed_at'] !== null && $r['reviewed_at'] >= $day,
            'cancelled' => false,
            default => true,
        }));
    }

    /** @return array{submitted:array,none:array,active:array,closed:array} */
    public static function board(int $familyId): array
    {
        $open = DB::all('SELECT * FROM (' . self::SELECT . ") x WHERE state IN ('none','assigned','submitted','returned') ORDER BY tx_id DESC", [$familyId]);
        $closed = DB::all('SELECT * FROM (' . self::SELECT . ") x WHERE state IN ('done','cancelled') ORDER BY COALESCE(reviewed_at, deducted_at) DESC LIMIT 15", [$familyId]);
        $pick = fn (array $states) => array_values(array_filter($open, fn ($r) => in_array($r['state'], $states, true)));
        return ['submitted' => $pick(['submitted']), 'none' => $pick(['none']), 'active' => $pick(['assigned', 'returned']), 'closed' => $closed];
    }

    public static function waitingCount(int $familyId): int
    {
        return (int) DB::value("SELECT COUNT(*) FROM recoveries WHERE family_id = ? AND status = 'submitted'", [$familyId]);
    }

    // ================== Tindakan ==================

    /** Beri tugasan bagi satu potongan, atau ubah tugasan yang belum dihantar. $d: task, guidance, due_on, needs_reflection */
    public static function assign(int $familyId, int $parentId, int $txId, array $d): void
    {
        $task = trim((string) ($d['task'] ?? ''));
        if ($task === '') {
            throw new RuntimeException('Tulis atau pilih tugasan pemulihan dahulu.');
        }
        DB::transaction(function () use ($familyId, $parentId, $txId, $d, $task) {
            $r = self::locked($familyId, $txId);
            if (!in_array($r['state'], ['none', 'assigned', 'returned'], true)) {
                throw new RuntimeException('Tugasan ini tidak boleh diubah lagi.');
            }
            $data = ['task' => $task, 'guidance' => $d['guidance'] ?? null, 'due_on' => $d['due_on'] ?? null,
                'needs_reflection' => empty($d['needs_reflection']) ? 0 : 1];
            if ($r['id']) {
                DB::update('recoveries', $data, 'id = :id', ['id' => $r['id']]);
            } else {
                DB::insert('recoveries', $data + ['family_id' => $familyId, 'child_id' => $r['child_id'], 'transaction_id' => $txId, 'created_by' => $parentId]);
            }
            Audit::log('recovery.assign', 'point_transaction', $txId, ['child' => (int) $r['child_id']]);
        });
    }

    /** Anak menghantar tugasan yang telah dibuat. Boleh dikemas kini selagi belum disemak. */
    public static function submit(int $familyId, int $childId, int $txId, array $reflection): void
    {
        DB::transaction(function () use ($familyId, $childId, $txId, $reflection) {
            $r = self::locked($familyId, $txId, $childId);
            if (!in_array($r['state'], self::OPEN, true)) {
                throw new RuntimeException('Tugasan ini telah selesai atau belum diberikan.');
            }
            $clean = [];
            foreach (self::QUESTIONS as $k => $q) {
                $v = trim((string) ($reflection[$k] ?? ''));
                if ($v === '' && $r['needs_reflection']) {
                    throw new RuntimeException('Jawab keempat-empat soalan dahulu, walaupun dengan ayat yang pendek.');
                }
                if ($v !== '') {
                    $clean[$k] = $v;
                }
            }
            DB::update('recoveries', ['status' => 'submitted', 'submitted_at' => now(),
                'reflection' => $clean ? json_encode($clean, JSON_UNESCAPED_UNICODE) : null], 'id = :id', ['id' => $r['id']]);
        });
    }

    /** Sahkan (GP dikembalikan) atau kembalikan dengan komen. Ibu bapa boleh mengesahkan terus bagi anak yang belum pandai menulis. */
    public static function review(int $familyId, int $parentId, int $txId, bool $approve, ?string $comment): void
    {
        DB::transaction(function () use ($familyId, $parentId, $txId, $approve, $comment) {
            $r = self::locked($familyId, $txId);
            if (!in_array($r['state'], $approve ? self::OPEN : ['submitted'], true)) {
                throw new RuntimeException('Tugasan ini tidak menunggu semakan.');
            }
            if (!$approve && !trim((string) $comment)) {
                throw new RuntimeException('Beritahu anak apa yang perlu dibaiki sebelum mengembalikannya.');
            }
            DB::update('recoveries', ['status' => $approve ? 'done' : 'returned', 'parent_comment' => $comment,
                'reviewed_by' => $parentId, 'reviewed_at' => now()], 'id = :id', ['id' => $r['id']]);
            if ($approve) {
                Tracker::restore($familyId, $parentId, $txId, 'Pemulihan');
            } else {
                Audit::log('recovery.return', 'point_transaction', $txId);
            }
        });
    }

    /** Potongan tersilap: GP dikembalikan tanpa tugasan. */
    public static function cancel(int $familyId, int $parentId, int $txId): void
    {
        DB::transaction(function () use ($familyId, $parentId, $txId) {
            $r = self::locked($familyId, $txId);
            Tracker::restore($familyId, $parentId, $txId, 'Potongan dibatalkan');
            $data = ['status' => 'cancelled', 'reviewed_by' => $parentId, 'reviewed_at' => now()];
            if ($r['id']) {
                DB::update('recoveries', $data, 'id = :id', ['id' => $r['id']]);
            } else {
                DB::insert('recoveries', $data + ['family_id' => $familyId, 'child_id' => $r['child_id'], 'transaction_id' => $txId, 'task' => '', 'created_by' => $parentId]);
            }
        });
    }

    /** Kunci baris potongan supaya dua tindakan serentak tidak memulangkan mata dua kali. */
    private static function locked(int $familyId, int $txId, ?int $childId = null): array
    {
        DB::one("SELECT id FROM point_transactions WHERE id = ? AND family_id = ? AND source = 'deduction' FOR UPDATE", [$txId, $familyId]);
        return self::find($familyId, $txId, $childId) ?? throw new RuntimeException('Rekod potongan tidak dijumpai.');
    }
}
