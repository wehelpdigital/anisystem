{{-- The plan comparison table (2026-10-01 to 2026-12-15). Paid plans only since 2026-12-15 (the owner): no page
     sets the plans side by side any more, so this draws nothing; /pricing/compare sends visitors to /pricing, and
     /pricing shows where the plans start (App\Support\Plans::line()). App\Support\PlanCompare keeps the rows, read
     off config/tiers.php, for any later use. Takes $pcApp and $pcCurrent, now unused. --}}
