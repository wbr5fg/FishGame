<?php
/**
 * Generates the pixel-art fish sprites in static/img/fish/*.svg.
 * Run once: php tools/make_sprites.php
 * Each sprite is drawn from a character grid; each character is a colour.
 */

$sprites = [
    'minnow' => [
        'pal' => ['b' => '#b9c7cc', 'd' => '#7f8f96', 'l' => '#e8eef0', 'f' => '#93a4ab', 'e' => '#111'],
        'art' => [
            '...............',
            'f......ddd.....',
            'ff..dbbbbbbb...',
            '.fbbbbbbbbbbbe.',
            '.fbbbbbbbbbbbbb',
            'ff..lllllllll..',
            'f..............',
        ]],
    'goldfish' => [
        'pal' => ['b' => '#ff8c1a', 'd' => '#e25b00', 'l' => '#ffc266', 'f' => '#ff6a00', 'e' => '#111', 'w' => '#fff'],
        'art' => [
            '.......ff.......',
            '......ffdd......',
            'ff...bbbbbbb....',
            'fff.bbbbbbbbbb..',
            '.ffbbbbbbbbbwe..',
            '.ffbbbbbbbbbbbbb',
            'fff.llllllllbb..',
            'ff...lllllll....',
            '.......ff.......',
        ]],
    'catfish' => [
        'pal' => ['b' => '#6d5a45', 'd' => '#4a3b2c', 'l' => '#b8a385', 'f' => '#57473a', 'e' => '#111', 'k' => '#d8cbb5'],
        'art' => [
            '.........dd.........',
            'f.......dddd........',
            'ff...bbbbbbbbbbb....',
            'fff.bbbbdbbbbdbbbb..',
            '.ffbbbbbbbbbbbbbbbe.',
            'fff.lllllllllllbbbbb',
            'ff....lllllllll..kkk',
            '..........ff...kk..k',
        ]],
    'barracuda' => [
        'pal' => ['b' => '#9fb3bd', 'd' => '#4d5e66', 'l' => '#e3ecef', 'f' => '#6f838c', 'e' => '#111'],
        'art' => [
            '..........d...d.........',
            'f.......ddddddd.........',
            'ff..bbbbbbbbbbbbbbbbbb..',
            '.ffbbdbbdbbdbbdbbdbbbbe.',
            '.ffbbbbbbbbbbbbbbbbbbbbbb',
            'ff..llllllllllllllllllb.',
            'f.........ll............',
        ]],
    'tuna' => [
        'pal' => ['b' => '#2d4f8a', 'd' => '#1b2f55', 'l' => '#dfe8f2', 'y' => '#f2c230', 'f' => '#f2c230', 'e' => '#111', 'w' => '#fff'],
        'art' => [
            '...........d...........',
            '..........ddd..........',
            'f......ddddddddd.......',
            'ff...bbbbbbbbbbbbbb....',
            'fff.bbbbbbbbbbbbbbbbwe.',
            '.ffbbbbbbbbbbbbbbbbbbbb',
            'fff.yyyyyyyyyyyyyyyyyb.',
            'ff....lllllllllllllll..',
            'f..........y...y.......',
        ]],
    'swordfish' => [
        'pal' => ['b' => '#3a4e8c', 'd' => '#222f5c', 'l' => '#cfd9ea', 'f' => '#2a3a6e', 'e' => '#111', 'g' => '#8796b8'],
        'art' => [
            '..........dd.................',
            '.........dddd................',
            'f.......ddddddd..............',
            'ff....bbbbbbbbbbbbb..........',
            'fff..bbbbbbbbbbbbbbbbe.......',
            '.ffbbbbbbbbbbbbbbbbbbbbgggggg',
            'fff..lllllllllllllllbb.......',
            'ff.........l.................',
        ]],
    'narwhal' => [
        'pal' => ['b' => '#8a9bb0', 'd' => '#5f6f84', 'l' => '#dfe6ee', 'f' => '#6f7f94', 'e' => '#111', 't' => '#f4ecd6'],
        'art' => [
            '........bbbbbbbbb.............',
            'f.....bbbbdbbbbbbbb...........',
            'ff...bbbdbbbbdbbbbbb..........',
            'fff.bbbbbbbbbbbbbbbbbe........',
            '.ffbbbbbbbbbbbbbbbbbbbbtttttttt',
            'fff.lllllllllllllllbbb........',
            'ff....lll......lll............',
        ]],
    'great-white-shark' => [
        'pal' => ['b' => '#6f8596', 'd' => '#4b5e6d', 'l' => '#eef2f4', 'f' => '#5a6f7f', 'e' => '#111', 'w' => '#fff', 'm' => '#c44'],
        'art' => [
            '...........d..............',
            '..........dd..............',
            '.........ddd..............',
            'f.......dddd..............',
            'ff....bbbbbbbbbbbbbb......',
            'fff.bbbbbbbbbbbbbbbbbbe...',
            '.ffbbbbbbbbbbbbbbbbbbbbbb.',
            'fff.lllllllllllllllwmwmwbb',
            'ff.......ll......llllll...',
            '...................ll.....',
        ]],
    'mermaid' => [
        'pal' => ['h' => '#d9412b', 's' => '#f5c9a6', 'e' => '#111', 't' => '#2fa37a', 'd' => '#1d7a5a',
                  'f' => '#5fd6b0', 'c' => '#b26be0'],
        'art' => [
            '.......................hhhh...',
            '.....................hhhhhhh..',
            'f...................hhhhssssh.',
            'ff.................hhhhsssess.',
            'fff..tttttttttttccchhhhsssss..',
            '.fftttdttdttdttdcccchhh.sss...',
            'fff..ttttttttttcccc.sssss.....',
            'ff..........ss....sss.........',
            'f...........................  ',
        ]],
    'giant-clam' => [
        'pal' => ['d' => '#5b3f8c', 'b' => '#8e6fd1', 'l' => '#c9b6f2', 'm' => '#f2a1b6', 'p' => '#ffffff', 'q' => '#dfe6ff'],
        'art' => [
            '.....dddddddddd.....',
            '...ddbbbbbbbbbbdd...',
            '..dbbldbbldbbldbbd..',
            '.dbbbldbbldbbldbbbd.',
            'dbbbbldbbldbbldbbbbd',
            '.dddddddddddddddddd.',
            '.mmmmmmmmmmmppmmmmm.',
            '.mmmmmmmmmmmpqmmmmm.',
            '.dddddddddddddddddd.',
            'dbbbbldbbldbbldbbbbd',
            '.dbbbldbbldbbldbbbd.',
            '...ddbbbbbbbbbbdd...',
            '.....dddddddddd.....',
        ]],
    'bigfin-squid' => [
        'pal' => ['p' => '#9b4fc2', 'd' => '#6a2f8f', 'k' => '#c58ae6', 't' => '#b866d9', 'e' => '#fff', 'x' => '#111'],
        'art' => [
            '.......................kk......',
            '.....................kkkkkk....',
            't...t...t.........ppppppppkk...',
            '.t.t.t.t.ttttttpppppdppppppkk..',
            'tttttttttttttttppppppppppdpppk.',
            '.t.t.t.t.tttttpexppppdppppppppp',
            'tttttttttttttttppppppppppdpppk.',
            '.t.t.t.t.ttttttpppppdppppppkk..',
            't...t...t.........ppppppppkk...',
            '.....................kkkkkk....',
            '.......................kk......',
        ]],
    'moby-dick' => [
        'pal' => ['w' => '#f4f4f0', 'g' => '#c9cdd1', 'd' => '#9aa1a8', 'f' => '#dcdfe2', 'e' => '#111', 's' => '#7f8a94'],
        'art' => [
            '.................................s.s.',
            'f.........wwwwwwwwwwwwwwwwwwwwww..s..',
            'ff......wwwwwwwwwwwwwwwwwwwwwwwwww...',
            'fff...wwwwwwgwwwwwwwgwwwwwwwwwwwwww..',
            '.ffwwwwwwwwwwwwwwwwwwwwwwwwwwwwwwwww.',
            '.ffwwwwwwwwwwwwwwwwwwwwwwwwwwwwwwewww',
            'fff..wwwwwwwwwwwwwwwwwwwwwwwwwwwwwwww',
            'ff.....ggggggggggggggggggggggggdddddd',
            'f..........gg........gg..............',
        ]],
];

$dir = __DIR__ . '/../static/img/fish';
@mkdir($dir, 0775, true);
foreach ($sprites as $name => $s) {
    $w = max(array_map('strlen', $s['art']));
    $h = count($s['art']);
    $rects = '';
    foreach ($s['art'] as $y => $row) {
        for ($x = 0; $x < strlen($row); $x++) {
            $c = $row[$x];
            if ($c !== '.' && isset($s['pal'][$c])) {
                $rects .= "<rect x=\"$x\" y=\"$y\" width=\"1.02\" height=\"1.02\" fill=\"{$s['pal'][$c]}\"/>";
            }
        }
    }
    $svg = "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $w $h\" width=\"" . ($w * 6) . '" height="' . ($h * 6)
         . "\" shape-rendering=\"crispEdges\">$rects</svg>\n";
    file_put_contents("$dir/$name.svg", $svg);
    echo "wrote $name.svg ({$w}x{$h})\n";
}
