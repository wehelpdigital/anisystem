<?php

namespace App\Support;

/**
 * The kinds of things a farm owns, for Equipment (2026-12-24, the owner: "have predefined types, think deeply about
 * it"). Grouped the way a farmer walks the shed: what moves water, what sprays, the tractors and machines, the
 * vehicles, engines and power tools, hand tools, drums, gallons and other containers, what the harvest needs, scales
 * and meters, and safety gear. Each type knows its usual unit (a hose comes in rolls, boots in pairs), which number
 * tells one apart from another (a vehicle's plate, an engine's serial), and what size means for it (a drum's
 * capacity, a hose's length), so the form asks the right thing.
 *
 * type => [name, local word, category, unit, id ('serial' | 'plate' | null), size hint]
 */
class EquipmentTypes
{
    /** category => [name, short line, icon colour, badge colour] */
    public const CATEGORIES = [
        'water' => ['Water and irrigation', 'Pumps, hoses, pipes and tanks', '#1f6fa8', '#e0f0fb'],
        'spray' => ['Spraying', 'Sprayers, mist blowers and drones', '#127a63', '#dcf4ec'],
        'machine' => ['Tractors and machines', 'Tractors, harvesters, threshers and mills', '#3f6d1f', '#e6f2da'],
        'vehicle' => ['Vehicles', 'Trucks, motorcycles and tricycles', '#3b4a63', '#e8ecf3'],
        'power' => ['Engines and power tools', 'Generators, grass cutters, chainsaws', '#a0620a', '#fff1d6'],
        'hand' => ['Hand tools', 'Bolos, shovels, hoes and wheelbarrows', '#7a4d22', '#f4e9dd'],
        'container' => ['Drums, gallons and containers', 'Drums, gallons, pails and crates', '#3f48a8', '#e7e9fb'],
        'harvest' => ['Harvest and drying', 'Tarpaulins, nets and sack sewing', '#8a6a00', '#fdf3c4'],
        'measure' => ['Scales, meters and gadgets', 'Scales, moisture meters, phones', '#6b3fa0', '#f0e6fb'],
        'safety' => ['Safety gear', 'Masks, boots, gloves and spray suits', '#b4461a', '#ffe7dc'],
        'other' => ['Other things', 'Anything else the farm owns', '#4b5563', '#eef0f3'],
    ];

    /** unit => [one, many] */
    public const UNITS = [
        'piece' => ['piece', 'pieces'],
        'unit' => ['unit', 'units'],
        'set' => ['set', 'sets'],
        'pair' => ['pair', 'pairs'],
        'roll' => ['roll', 'rolls'],
    ];

    public const TYPES = [
        // Water and irrigation.
        'water_pump' => ['Water pump (engine)', 'Bomba ng tubig', 'water', 'unit', 'serial', 'Size and power, like 3 inch, 6.5 HP'],
        'electric_pump' => ['Electric water pump', 'De kuryenteng bomba', 'water', 'unit', 'serial', 'Power, like 1 HP, 220 V'],
        'submersible_pump' => ['Submersible pump', 'Submersible', 'water', 'unit', 'serial', 'Power and size, like 1.5 HP, 2 inch'],
        'solar_pump' => ['Solar pump set', 'Solar na bomba', 'water', 'set', 'serial', 'Pump power and number of panels'],
        'hose' => ['Hose', 'Hos', 'water', 'roll', null, 'Length and size, like 50 m, 1 inch'],
        'layflat_hose' => ['Lay flat hose', 'Lay flat', 'water', 'roll', null, 'Length and size, like 100 m, 3 inch'],
        'suction_hose' => ['Suction hose', 'Suction', 'water', 'piece', null, 'Length and size, like 6 m, 3 inch'],
        'pipe' => ['Pipe (PVC or GI)', 'Tubo', 'water', 'piece', null, 'Size and length, like 2 inch, 6 m'],
        'sprinkler' => ['Sprinkler', 'Sprinkler', 'water', 'piece', null, 'Kind or reach, like impact, 12 m'],
        'drip_kit' => ['Drip line or drip kit', 'Drip', 'water', 'set', null, 'Length or area it covers'],
        'water_tank' => ['Water tank', 'Tangke ng tubig', 'water', 'piece', null, 'Capacity, like 1,000 L'],

        // Spraying.
        'knapsack_sprayer' => ['Knapsack sprayer', 'Sprayer na pasan', 'spray', 'piece', null, 'Capacity, like 16 L'],
        'battery_sprayer' => ['Battery sprayer', 'De bateryang sprayer', 'spray', 'piece', 'serial', 'Capacity, like 16 L'],
        'power_sprayer' => ['Power sprayer (engine)', 'Power sprayer', 'spray', 'unit', 'serial', 'Capacity, like 25 L'],
        'mist_blower' => ['Mist blower', 'Mist blower', 'spray', 'unit', 'serial', 'Capacity, like 14 L'],
        'boom_sprayer' => ['Boom sprayer', 'Boom sprayer', 'spray', 'unit', 'serial', 'Boom width and tank, like 6 m, 400 L'],
        'spray_drone' => ['Spray drone', 'Drone pang spray', 'spray', 'unit', 'serial', 'Tank size, like 10 L'],

        // Tractors and machines.
        'tractor' => ['Four wheel tractor', 'Traktora', 'machine', 'unit', 'plate', 'Power, like 45 HP'],
        'hand_tractor' => ['Hand tractor', 'Kuliglig', 'machine', 'unit', 'serial', 'Engine power, like 10 HP'],
        'rotavator' => ['Rotavator or rotary tiller', 'Rotavator', 'machine', 'unit', 'serial', 'Working width, like 1.5 m'],
        'plow_harrow' => ['Plow or harrow', 'Araro o suyod', 'machine', 'unit', null, 'Kind, like disc plow or comb harrow'],
        'transplanter' => ['Rice transplanter', 'Transplanter', 'machine', 'unit', 'serial', 'Rows, like 4 rows'],
        'seeder' => ['Seeder or planter', 'Seeder', 'machine', 'unit', 'serial', 'Rows or kind, like drum seeder'],
        'combine' => ['Combine harvester', 'Combine', 'machine', 'unit', 'plate', 'Model size, like 2 m cut'],
        'reaper' => ['Reaper', 'Reaper', 'machine', 'unit', 'serial', 'Cut width'],
        'thresher' => ['Thresher', 'Thresher', 'machine', 'unit', 'serial', 'Capacity, like 1 t per hour'],
        'corn_sheller' => ['Corn sheller', 'Sheller ng mais', 'machine', 'unit', 'serial', 'Capacity, like 2 t per hour'],
        'rice_mill' => ['Rice mill', 'Kiskisan', 'machine', 'unit', 'serial', 'Capacity'],
        'dryer' => ['Grain dryer', 'Dryer', 'machine', 'unit', 'serial', 'Capacity, like 6 t a batch'],
        'trailer' => ['Trailer or cart', 'Kariton', 'machine', 'unit', null, 'Load, like 1 t'],

        // Vehicles.
        'truck' => ['Truck', 'Trak', 'vehicle', 'unit', 'plate', 'Kind and load, like 6 wheeler, 4 t'],
        'pickup' => ['Pickup or van', 'Pickup', 'vehicle', 'unit', 'plate', 'Model'],
        'motorcycle' => ['Motorcycle', 'Motor', 'vehicle', 'unit', 'plate', 'Engine, like 125 cc'],
        'tricycle' => ['Tricycle or kolong kolong', 'Tricycle', 'vehicle', 'unit', 'plate', 'Engine, like 150 cc'],
        'bicycle' => ['Bicycle', 'Bisikleta', 'vehicle', 'unit', null, 'Kind'],

        // Engines and power tools.
        'grass_cutter' => ['Grass cutter', 'Grass cutter', 'power', 'unit', 'serial', 'Engine, like 2 stroke 43 cc'],
        'chainsaw' => ['Chainsaw', 'Lagare (chainsaw)', 'power', 'unit', 'serial', 'Bar length, like 18 inch'],
        'generator' => ['Generator', 'Generator', 'power', 'unit', 'serial', 'Power, like 5 kW'],
        'engine' => ['Spare engine', 'Makina', 'power', 'unit', 'serial', 'Power, like 7 HP'],
        'welding' => ['Welding machine', 'Welding', 'power', 'unit', 'serial', 'Amps, like 200 A'],
        'compressor' => ['Air compressor', 'Compressor', 'power', 'unit', 'serial', 'Tank, like 50 L'],
        'power_tool' => ['Drill, grinder or other power tool', 'Power tool', 'power', 'unit', 'serial', 'Kind and power'],
        'solar_panel' => ['Solar panel', 'Solar panel', 'power', 'piece', null, 'Watts, like 300 W'],
        'battery' => ['Battery', 'Baterya', 'power', 'piece', null, 'Volts and size, like 12 V, 100 Ah'],

        // Hand tools.
        'bolo' => ['Bolo', 'Itak', 'hand', 'piece', null, ''],
        'sickle' => ['Sickle', 'Karit', 'hand', 'piece', null, ''],
        'shovel' => ['Shovel', 'Pala', 'hand', 'piece', null, ''],
        'hoe' => ['Hoe', 'Asarol', 'hand', 'piece', null, ''],
        'rake' => ['Rake', 'Kalaykay', 'hand', 'piece', null, ''],
        'pickaxe' => ['Pickaxe', 'Piko', 'hand', 'piece', null, ''],
        'crowbar' => ['Crowbar', 'Bareta', 'hand', 'piece', null, ''],
        'pruner' => ['Pruning shears', 'Gunting pang prune', 'hand', 'piece', null, ''],
        'wheelbarrow' => ['Wheelbarrow', 'Kartilya', 'hand', 'piece', null, ''],
        'ladder' => ['Ladder', 'Hagdan', 'hand', 'piece', null, 'Height, like 8 ft'],
        'hand_tool' => ['Other hand tool', 'Gamit', 'hand', 'piece', null, ''],

        // Drums, gallons and containers.
        'drum' => ['Drum', 'Drum', 'container', 'piece', null, 'Capacity, like 200 L'],
        'gallon' => ['Gallon container', 'Galon', 'container', 'piece', null, 'Capacity, like 20 L'],
        'fuel_can' => ['Fuel can', 'Lalagyan ng gasolina', 'container', 'piece', null, 'Capacity, like 20 L'],
        'pail' => ['Pail', 'Balde', 'container', 'piece', null, 'Capacity, like 20 L'],
        'basin' => ['Basin', 'Palanggana', 'container', 'piece', null, 'Size'],
        'crate' => ['Crate', 'Kaing o crate', 'container', 'piece', null, 'Kind, like plastic crate'],
        'sack' => ['Reusable sacks', 'Sako', 'container', 'piece', null, 'Size, like 50 kg'],
        'bin' => ['Storage box or bin', 'Lalagyan', 'container', 'piece', null, 'Size'],

        // Harvest and drying.
        'tarpaulin' => ['Tarpaulin or drying mat', 'Lona o trapal', 'harvest', 'piece', null, 'Size, like 4 x 6 m'],
        'net' => ['Net (drying, shade or bird net)', 'Lambat', 'harvest', 'roll', null, 'Size, like 50 m'],
        'sewing' => ['Sack sewing machine', 'Pantahi ng sako', 'harvest', 'unit', 'serial', 'Kind, like handheld'],
        'harvest_tool' => ['Other harvest tool', 'Gamit sa ani', 'harvest', 'piece', null, ''],

        // Scales, meters and gadgets.
        'scale' => ['Weighing scale', 'Timbangan', 'measure', 'unit', 'serial', 'Capacity, like 300 kg'],
        'moisture_meter' => ['Grain moisture meter', 'Moisture meter', 'measure', 'unit', 'serial', 'Model'],
        'soil_meter' => ['Soil or pH meter', 'Soil meter', 'measure', 'unit', 'serial', 'Model'],
        'rain_gauge' => ['Rain gauge', 'Panukat ng ulan', 'measure', 'piece', null, ''],
        'leaf_chart' => ['Leaf color chart', 'LCC', 'measure', 'piece', null, ''],
        'phone' => ['Phone or tablet', 'Cellphone', 'measure', 'unit', 'serial', 'Model'],
        'drone_camera' => ['Drone with camera', 'Drone', 'measure', 'unit', 'serial', 'Model'],
        'flashlight' => ['Flashlight', 'Flashlight', 'measure', 'piece', null, ''],

        // Safety gear.
        'mask' => ['Mask or respirator', 'Mask', 'safety', 'piece', null, 'Kind, like half face respirator'],
        'boots' => ['Boots', 'Bota', 'safety', 'pair', null, 'Size'],
        'gloves' => ['Gloves', 'Guwantes', 'safety', 'pair', null, 'Kind, like rubber'],
        'goggles' => ['Goggles', 'Goggles', 'safety', 'piece', null, ''],
        'spray_suit' => ['Spray suit or raincoat', 'Kapote', 'safety', 'piece', null, 'Size'],
        'hat' => ['Hat or helmet', 'Sumbrero', 'safety', 'piece', null, ''],

        // Anything else.
        'other' => ['Something else', 'Iba pa', 'other', 'piece', null, ''],
    ];

    /** The drawn icon for a category (stroke icons, the dashboard's line). */
    public const ICONS = [
        'water' => '<path d="M12 3.5c3.1 3.7 5.6 6.7 5.6 9.7a5.6 5.6 0 0 1-11.2 0c0-3 2.5-6 5.6-9.7z" fill="currentColor" fill-opacity=".22"/><path d="M9.3 14.3a3 3 0 0 0 2.6 2.5"/>',
        'spray' => '<rect x="4" y="6.5" width="8" height="13" rx="2.6" fill="currentColor" fill-opacity=".22"/><path d="M7 6.5V4.6h2v1.9M12 15.5h3.2l3-6.3"/><path d="M19.4 6.8l1.4-1M20 9.3l1.7-.1M18 5.6l.4-1.6"/>',
        'machine' => '<circle cx="7.5" cy="16" r="3.6" fill="currentColor" fill-opacity=".22"/><circle cx="17.6" cy="17.2" r="2.4"/><path d="M4.4 12.6V8h6.2l1.6 5.3h5.4a2 2 0 0 1 2 2v.6M14.2 13.3V9.6h3M6.2 8V5.3"/>',
        'vehicle' => '<path d="M3 6.5h11v9.2H3z" fill="currentColor" fill-opacity=".22"/><path d="M14 9.4h3.6l2.9 3.3v3H14"/><circle cx="7" cy="17.3" r="1.9"/><circle cx="17" cy="17.3" r="1.9"/>',
        'power' => '<circle cx="12" cy="12" r="3.3" fill="currentColor" fill-opacity=".22"/><path d="M12 3v2.3M12 18.7V21M3 12h2.3M18.7 12H21M5.6 5.6l1.7 1.7M16.7 16.7l1.7 1.7M5.6 18.4l1.7-1.7M16.7 7.3l1.7-1.7"/>',
        'hand' => '<path d="M13.6 10.4 20 4M18.1 2.7l3.2 3.2"/><path d="M13.9 10.1l-1.9-1.9-6.6 6.6a3.4 3.4 0 0 0 4.8 4.8l6.6-6.6z" fill="currentColor" fill-opacity=".22"/>',
        'container' => '<ellipse cx="12" cy="5.6" rx="6.5" ry="2.3"/><path d="M5.5 5.6v12.8c0 1.3 2.9 2.3 6.5 2.3s6.5-1 6.5-2.3V5.6" fill="currentColor" fill-opacity=".22"/><path d="M5.5 10.6c0 1.3 2.9 2.3 6.5 2.3s6.5-1 6.5-2.3M5.5 15c0 1.3 2.9 2.3 6.5 2.3s6.5-1 6.5-2.3"/>',
        'harvest' => '<path d="M12 21V8.5"/><path d="M12 8.5c-2.5 0-4-1.6-4-4 2.5 0 4 1.6 4 4zm0 0c2.5 0 4-1.6 4-4-2.5 0-4 1.6-4 4zm0 5c-2.5 0-4-1.6-4-4 2.5 0 4 1.6 4 4zm0 0c2.5 0 4-1.6 4-4-2.5 0-4 1.6-4 4z" fill="currentColor" fill-opacity=".22"/>',
        'measure' => '<path d="M12 4v16M7.5 20h9M4.5 7h15"/><path d="M5 7.2 2.6 13a2.6 2.6 0 0 0 4.8 0zM19 7.2 16.6 13a2.6 2.6 0 0 0 4.8 0z" fill="currentColor" fill-opacity=".22"/>',
        'safety' => '<path d="M4 16.2a8 8 0 0 1 16 0z" fill="currentColor" fill-opacity=".22"/><path d="M2.8 16.2h18.4v2.6H2.8zM12 8.2V5.6M9 8.8v1.6M15 8.8v1.6"/>',
        'other' => '<path d="M3.6 7.5 12 3.6l8.4 3.9v9L12 20.4l-8.4-3.9z" fill="currentColor" fill-opacity=".22"/><path d="M3.6 7.5 12 11.4l8.4-3.9M12 11.4v9"/>',
    ];

    public static function has(?string $type): bool
    {
        return $type !== null && isset(self::TYPES[$type]);
    }

    public static function categoryOf(?string $type): string
    {
        return self::TYPES[$type][2] ?? 'other';
    }

    public static function unitSays(?string $unit, int $qty): string
    {
        [$one, $many] = self::UNITS[$unit] ?? self::UNITS['piece'];

        return number_format($qty) . ' ' . ($qty === 1 ? $one : $many);
    }

    public static function svg(string $category, string $class = ''): string
    {
        $paths = self::ICONS[$category] ?? self::ICONS['other'];

        return '<svg' . ($class !== '' ? ' class="' . e($class) . '"' : '') . ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
    }

    /** Everything the page's script needs, in one object. */
    public static function forBrowser(): array
    {
        $types = [];
        foreach (self::TYPES as $key => [$name, $local, $cat, $unit, $id, $hint]) {
            $types[$key] = ['name' => $name, 'local' => $local, 'cat' => $cat, 'unit' => $unit, 'id' => $id, 'hint' => $hint];
        }
        $cats = [];
        foreach (self::CATEGORIES as $key => [$name, $line, $c, $b]) {
            $cats[$key] = ['name' => $name, 'line' => $line, 'c' => $c, 'b' => $b, 'svg' => self::svg($key)];
        }

        return ['types' => $types, 'cats' => $cats, 'units' => self::UNITS];
    }
}
