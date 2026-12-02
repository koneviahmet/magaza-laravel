<?php

declare(strict_types=1);

namespace App\Console\Commands\Store;

use App\Support\Install\Doctor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Site sağlık ve yayın öncesi denetimi (canlıda kritik eksikler hata sayılır).')]
#[Signature('store:doctor {--json : Makine okur çıktı}')]
class DoctorCommand extends Command
{
    public function handle(Doctor $doctor): int
    {
        $results = $doctor->run();

        if ($this->option('json')) {
            $this->line((string) json_encode($results, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } else {
            $icon = [Doctor::OK => '<fg=green>✓</>', Doctor::WARN => '<fg=yellow>!</>', Doctor::FAIL => '<fg=red>✗</>'];
            $this->table(['', 'Grup', 'Kontrol', 'Ayrıntı'], array_map(fn (array $r): array => [$icon[$r['status']], $r['group'], $r['check'], $r['detail']], $results));
            $counts = collect($results)->countBy('status');
            $this->line(sprintf('%d tamam · %d uyarı · %d hata', $counts[Doctor::OK] ?? 0, $counts[Doctor::WARN] ?? 0, $counts[Doctor::FAIL] ?? 0));
        }

        return Doctor::hasFailures($results) ? self::FAILURE : self::SUCCESS;
    }
}
