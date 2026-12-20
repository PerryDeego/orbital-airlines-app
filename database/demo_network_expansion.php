<?php
declare(strict_types=1);

return [
    'airports' => [
        ['ORD', "O'Hare International Airport", 'Chicago', 'United States', 'US', 'America/Chicago'],
        ['SFO', 'San Francisco International Airport', 'San Francisco', 'United States', 'US', 'America/Los_Angeles'],
        ['MEX', 'Mexico City International Airport', 'Mexico City', 'Mexico', 'MX', 'America/Mexico_City'],
        ['GRU', 'São Paulo/Guarulhos International Airport', 'São Paulo', 'Brazil', 'BR', 'America/Sao_Paulo'],
        ['MAD', 'Adolfo Suárez Madrid–Barajas Airport', 'Madrid', 'Spain', 'ES', 'Europe/Madrid'],
        ['DOH', 'Hamad International Airport', 'Doha', 'Qatar', 'QA', 'Asia/Qatar'],
        ['DEL', 'Indira Gandhi International Airport', 'New Delhi', 'India', 'IN', 'Asia/Kolkata'],
        ['SYD', 'Sydney Kingsford Smith Airport', 'Sydney', 'Australia', 'AU', 'Australia/Sydney'],
    ],
    'aircraft' => [
        [
            'code' => 'E190', 'name' => 'Embraer E190', 'manufacturer' => 'Embraer',
            'description' => 'Regional twinjet configured for short-haul services.',
            'exit_rows' => '12,13', 'extra_legroom_rows' => '4,12',
            'cabins' => [
                ['business', 'Business', 1, 3, 'AB-CD'],
                ['economy', 'Economy', 4, 24, 'AB-CD'],
            ],
        ],
        [
            'code' => 'A21N', 'name' => 'Airbus A321neo', 'manufacturer' => 'Airbus',
            'description' => 'Single-aisle aircraft for medium-haul routes.',
            'exit_rows' => '10,11,12', 'extra_legroom_rows' => '4,10',
            'cabins' => [
                ['business', 'Business', 1, 3, 'AB-CD'],
                ['premium', 'Premium Economy', 4, 5, 'ABC-DEF'],
                ['economy', 'Economy', 6, 26, 'ABC-DEF'],
            ],
        ],
        [
            'code' => 'A223', 'name' => 'Airbus A220-300', 'manufacturer' => 'Airbus',
            'description' => 'Efficient narrow-body aircraft for regional and medium-haul routes.',
            'exit_rows' => '12,13', 'extra_legroom_rows' => '4,12',
            'demo_route' => ['JFK', 'ORD'],
            'cabins' => [
                ['business', 'Business', 1, 3, 'AB-CD'],
                ['economy', 'Economy', 4, 25, 'ABC-DEF'],
            ],
        ],
        [
            'code' => 'B38M', 'name' => 'Boeing 737 MAX 8', 'manufacturer' => 'Boeing',
            'description' => 'Single-aisle aircraft for short and medium-haul services.',
            'exit_rows' => '12,13', 'extra_legroom_rows' => '5,12',
            'demo_route' => ['MIA', 'MEX'],
            'cabins' => [
                ['business', 'Business', 1, 4, 'AB-CD'],
                ['economy', 'Economy', 5, 32, 'ABC-DEF'],
            ],
        ],
        [
            'code' => 'A339', 'name' => 'Airbus A330-900neo', 'manufacturer' => 'Airbus',
            'description' => 'Long-range wide-body aircraft with Business, Premium Economy and Economy cabins.',
            'exit_rows' => '20,21', 'extra_legroom_rows' => '10,20',
            'demo_route' => ['GRU', 'LHR'],
            'cabins' => [
                ['business', 'Business', 1, 6, 'AB-CD'],
                ['premium', 'Premium Economy', 7, 10, 'ABC-DEF'],
                ['economy', 'Economy', 11, 40, 'ABC-DEF'],
            ],
        ],
        [
            'code' => 'B77W', 'name' => 'Boeing 777-300ER', 'manufacturer' => 'Boeing',
            'description' => 'High-capacity long-haul wide-body aircraft.',
            'exit_rows' => '18,19', 'extra_legroom_rows' => '12,18',
            'demo_route' => ['DOH', 'LHR'],
            'cabins' => [
                ['first', 'First', 1, 2, 'AB-CD'],
                ['business', 'Business', 3, 8, 'AB-CD'],
                ['premium', 'Premium Economy', 9, 12, 'ABC-DEF'],
                ['economy', 'Economy', 13, 48, 'ABC-DEF'],
            ],
        ],
        [
            'code' => 'A388', 'name' => 'Airbus A380-800', 'manufacturer' => 'Airbus',
            'description' => 'Double-deck, high-capacity aircraft for flagship long-haul routes.',
            'exit_rows' => '20,21', 'extra_legroom_rows' => '16,20',
            'demo_route' => ['SYD', 'SIN'],
            'cabins' => [
                ['first', 'First', 1, 2, 'AB-CD'],
                ['business', 'Business', 3, 9, 'AB-CD'],
                ['premium', 'Premium Economy', 10, 15, 'ABC-DEF'],
                ['economy', 'Economy', 16, 65, 'ABC-DEF'],
            ],
        ],
    ],
    'route_pairs' => [
        ['JFK', 'ORD', 1180, 160, 0, 180],
        ['LAX', 'SFO', 545, 90, 0, 120],
        ['MIA', 'MEX', 2060, 200, 1, 260],
        ['GRU', 'LHR', 9500, 690, 1, 650],
        ['MAD', 'AMS', 1480, 165, 1, 180],
        ['DOH', 'LHR', 5250, 430, 1, 460],
        ['DEL', 'DXB', 2190, 210, 1, 300],
        ['SYD', 'SIN', 6300, 490, 1, 480],
    ],
];
