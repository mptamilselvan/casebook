<?php

namespace Database\Seeders;

use App\Models\CaseType;
use Illuminate\Database\Seeder;

class CaseTypeSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['O.S' => 'O.S.', 'O.P' => 'O.P.', 'A.S' => 'A.S.'] as $from => $to) {
            CaseType::query()->where('code', $from)->whereNull('court_type')->update(['code' => $to]);
        }

        foreach (['district', 'high', 'supreme'] as $courtType) {
            foreach ($this->types()[$courtType] as $index => $type) {
                $values = [
                    'name' => $type['name'],
                    'category' => $this->category($type['code'], $type['name']),
                    'court_type' => $courtType,
                    'sort_order' => $index + 1,
                ];

                $found = CaseType::query()
                    ->where('code', $type['code'])
                    ->where('court_type', $courtType)
                    ->first();
                if ($found) {
                    $found->update($values);

                    continue;
                }

                $legacy = CaseType::query()
                    ->where('code', $type['code'])
                    ->whereNull('court_type')
                    ->first();
                if ($legacy) {
                    $legacy->update($values);

                    continue;
                }

                CaseType::query()->create([
                    'code' => $type['code'],
                    ...$values,
                ]);
            }
        }
    }

    /**
     * @return array<string, list<array{code: string, name: string}>>
     */
    private function types(): array
    {
        return [
            'supreme' => [
                ['code' => 'SLP (C)', 'name' => 'Special Leave Petition (Civil)'],
                ['code' => 'SLP (Crl.)', 'name' => 'Special Leave Petition (Criminal)'],
                ['code' => 'C.A.', 'name' => 'Civil Appeal'],
                ['code' => 'Crl.A.', 'name' => 'Criminal Appeal'],
                ['code' => 'W.P. (C)', 'name' => 'Writ Petition (Civil)'],
                ['code' => 'W.P. (Crl.)', 'name' => 'Writ Petition (Criminal)'],
                ['code' => 'T.P. (C)', 'name' => 'Transfer Petition (Civil)'],
                ['code' => 'T.P. (Crl.)', 'name' => 'Transfer Petition (Criminal)'],
                ['code' => 'R.P. (C)', 'name' => 'Review Petition (Civil)'],
                ['code' => 'R.P. (Crl.)', 'name' => 'Review Petition (Criminal)'],
                ['code' => 'Cur.P. (C)', 'name' => 'Curative Petition (Civil)'],
                ['code' => 'Cur.P. (Crl.)', 'name' => 'Curative Petition (Criminal)'],
                ['code' => 'M.A.', 'name' => 'Miscellaneous Application'],
                ['code' => 'I.A.', 'name' => 'Interlocutory Application'],
                ['code' => 'Cont.P. (C)', 'name' => 'Contempt Petition (Civil)'],
                ['code' => 'Cont.P. (Crl.)', 'name' => 'Contempt Petition (Criminal)'],
                ['code' => 'T.C. (C)', 'name' => 'Transferred Case (Civil)'],
                ['code' => 'T.C. (Crl.)', 'name' => 'Transferred Case (Criminal)'],
                ['code' => 'O.S.', 'name' => 'Original Suit'],
                ['code' => 'A.P.', 'name' => 'Arbitration Petition'],
            ],
            'high' => [
                ['code' => 'W.P.', 'name' => 'Writ Petition'],
                ['code' => 'W.P.(C)', 'name' => 'Writ Petition (Civil)'],
                ['code' => 'W.P.(Crl.)', 'name' => 'Writ Petition (Criminal)'],
                ['code' => 'W.A.', 'name' => 'Writ Appeal'],
                ['code' => 'H.C.P.', 'name' => 'Habeas Corpus Petition'],
                ['code' => 'Cont.P.', 'name' => 'Contempt Petition'],
                ['code' => 'Rev.Apl.', 'name' => 'Review Application'],
                ['code' => 'Tr.P.', 'name' => 'Transfer Petition'],
                ['code' => 'C.R.P.', 'name' => 'Civil Revision Petition'],
                ['code' => 'Crl.O.P.', 'name' => 'Criminal Original Petition'],
                ['code' => 'Crl.A.', 'name' => 'Criminal Appeal'],
                ['code' => 'Crl.R.C.', 'name' => 'Criminal Revision Case'],
                ['code' => 'C.M.A.', 'name' => 'Civil Miscellaneous Appeal'],
                ['code' => 'S.A.', 'name' => 'Second Appeal'],
                ['code' => 'O.S.A.', 'name' => 'Original Side Appeal'],
            ],
            'district' => [
                ['code' => 'O.S.', 'name' => 'Original Suit'],
                ['code' => 'O.P.', 'name' => 'Original Petition'],
                ['code' => 'A.S.', 'name' => 'Appeal Suit'],
                ['code' => 'E.P.', 'name' => 'Execution Petition'],
                ['code' => 'R.C.O.P.', 'name' => 'Rent Control Original Petition'],
                ['code' => 'R.C.A.', 'name' => 'Rent Control Appeal'],
                ['code' => 'H.M.O.P.', 'name' => 'Hindu Marriage Original Petition'],
                ['code' => 'C.R.P.', 'name' => 'Civil Revision Petition'],
                ['code' => 'L.A.O.P.', 'name' => 'Land Acquisition Original Petition'],
                ['code' => 'S.C.C.', 'name' => 'Small Cause Court Case / Small Cause Suit'],
                ['code' => 'C.C.', 'name' => 'Calendar Case'],
                ['code' => 'S.T.C.', 'name' => 'Summary Trial Case'],
                ['code' => 'S.C.', 'name' => 'Sessions Case'],
                ['code' => 'P.R.C.', 'name' => 'Preliminary Register Case'],
                ['code' => 'Crl.M.P.', 'name' => 'Criminal Miscellaneous Petition'],
                ['code' => 'Crl.A.', 'name' => 'Criminal Appeal'],
                ['code' => 'Crl.O.P.', 'name' => 'Criminal Original Petition'],
                ['code' => 'D.V.C.', 'name' => 'Domestic Violence Case'],
                ['code' => 'M.C.', 'name' => 'Maintenance Case / Miscellaneous Case depending on court and statute'],
                ['code' => 'M.C.O.P.', 'name' => 'Motor Accident Claims Original Petition'],
                ['code' => 'M.V.O.P.', 'name' => 'Motor Vehicle Original Petition'],
                ['code' => 'C.M.A.', 'name' => 'Civil Miscellaneous Appeal'],
                ['code' => 'I.D.', 'name' => 'Industrial Dispute'],
                ['code' => 'C.S.', 'name' => 'Commercial Suit'],
                ['code' => 'Arb.O.P.', 'name' => 'Arbitration Original Petition'],
                ['code' => 'I.P.', 'name' => 'Insolvency Petition'],
                ['code' => 'C.P.', 'name' => 'Company Petition / Claim Petition / Contempt Petition depending on context'],
            ],
        ];
    }

    private function category(string $code, string $name): string
    {
        $text = strtolower($code.' '.$name);
        foreach (['crl', 'criminal', 'calendar', 'sessions', 'summary trial', 'preliminary', 'domestic', 'maintenance'] as $needle) {
            if (str_contains($text, $needle)) {
                return 'criminal';
            }
        }

        return 'civil';
    }
}
