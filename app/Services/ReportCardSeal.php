<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;

class ReportCardSeal
{
    public function position(int $schoolId, int $examId, int $classId, int $enrollmentId): ?array
    {
        $totals = DB::table('result_candidates as c')
            ->join('result_assessments as a', fn ($join) => $join->on('a.id', '=', 'c.assessment_id')->on('a.school_id', '=', 'c.school_id'))
            ->join('school_class_sections as sec', fn ($join) => $join->on('sec.id', '=', 'a.section_id')->on('sec.school_id', '=', 'a.school_id'))
            ->leftJoin('result_entries as r', fn ($join) => $join->on('r.candidate_id', '=', 'c.id')->on('r.school_id', '=', 'c.school_id'))
            ->where('c.school_id', $schoolId)->where('a.exam_id', $examId)->where('sec.school_class_id', $classId)->whereNull('a.deleted_at')
            ->groupBy('c.enrollment_id')->select('c.enrollment_id')
            ->selectRaw("SUM(CASE WHEN r.status = 'exempt' THEN 0 ELSE a.maximum_marks END) as possible")
            ->selectRaw("SUM(CASE WHEN r.status = 'scored' THEN r.marks ELSE 0 END) as earned")
            ->selectRaw("SUM(CASE WHEN r.status IS NULL OR r.status = 'pending' THEN 1 ELSE 0 END) as missing");
        $eligible = DB::query()->fromSub($totals, 'totals')->where('missing', 0)->where('possible', '>', 0)
            ->select('enrollment_id')->selectRaw('ROUND(earned * 100.0 / possible, 2) as percent');
        $ranked = DB::query()->fromSub($eligible, 'eligible')->select('enrollment_id')
            ->selectRaw('DENSE_RANK() OVER (ORDER BY percent DESC) as position')
            ->selectRaw('COUNT(*) OVER () as cohort_size');
        $row = DB::query()->fromSub($ranked, 'ranked')->where('enrollment_id', $enrollmentId)->first();

        return $row ? ['position' => (int) $row->position, 'cohort_size' => (int) $row->cohort_size] : null;
    }

    public function digest(array $payload): string
    {
        $canonical = json_decode(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        unset($canonical['verification'], $canonical['schoolDetails']['logoUrl'], $canonical['student']['photo_path']);

        return hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public function qr(string $url): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd()));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($url));
    }
}
