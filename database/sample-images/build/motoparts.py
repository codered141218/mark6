"""
Draws the illustrated product pictures for the "motoparts" sample catalog (database/sample-images/motoparts).
Writes one SVG per picture plus map.json (item name -> picture file). render.js turns the SVGs into WebP.

    python3 database/sample-images/build/motoparts.py && node database/sample-images/build/render.js motoparts

These are simple drawings made for the demo data, not photos of the real products.
"""
import json
import os
import re

OUT = os.path.join(os.path.dirname(__file__), '..', 'motoparts')
SVG_DIR = os.path.join(os.path.dirname(__file__), 'svg', 'motoparts')
W, H = 400, 300


def esc(t):
    return t.replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;')


def wrap(inner, bg='#ffffff', shadow=True):
    sh = '<ellipse cx="200" cy="272" rx="150" ry="12" fill="#000" opacity=".10"/>' if shadow else ''
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W} {H}" width="{W}" height="{H}">'
            f'<defs><linearGradient id="gl" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".55"/>'
            f'<stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>'
            f'<linearGradient id="dk" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#3b4654"/><stop offset=".55" stop-color="#11161c"/>'
            f'<stop offset="1" stop-color="#05070a"/></linearGradient>'
            f'<linearGradient id="smoke" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#9fb3c8" stop-opacity=".55"/>'
            f'<stop offset="1" stop-color="#3a4a5c" stop-opacity=".55"/></linearGradient></defs>'
            f'<rect width="{W}" height="{H}" fill="{bg}"/>{sh}{inner}</svg>')


def text(x, y, t, size=18, fill='#fff', weight=800, anchor='middle', family='Arial, Helvetica, sans-serif', extra=''):
    return (f'<text x="{x}" y="{y}" font-family="{family}" font-size="{size}" font-weight="{weight}" fill="{fill}" '
            f'text-anchor="{anchor}" {extra}>{esc(t)}</text>')


# ---------------------------------------------------------------- helmets
SHELL = 'M70 196 C58 112 122 46 212 42 C292 39 344 96 349 162 L351 206 C351 229 336 242 312 243 L122 247 C94 247 74 228 70 196 Z'
SHELL_OPEN = 'M70 196 C58 112 122 46 212 42 C292 39 340 92 346 146 L300 154 C280 157 268 175 266 204 L263 244 L122 247 C94 247 74 228 70 196 Z'


def helmet(kind, shell, accent, accent2=None, brand='', dual=False, outline=None, matte=False, retro=False):
    outline = outline or shell
    stroke = f'stroke="{outline}" stroke-width="2"' if outline != shell else ''
    parts = []
    path = SHELL_OPEN if kind == 'open' else SHELL
    parts.append(f'<path d="{path}" fill="{shell}" {stroke}/>')
    # racing stripe over the dome
    parts.append(f'<path d="M96 132 C130 74 196 58 262 66 C296 71 320 88 334 110 L322 118 C300 92 266 80 226 80 C170 80 126 104 106 140 Z" fill="{accent}"/>')
    if accent2:
        parts.append(f'<path d="M104 146 C128 108 170 88 222 88 C262 88 296 100 318 124 L312 130 C292 110 260 99 222 99 C176 99 138 118 112 152 Z" fill="{accent2}"/>')
    # neck roll / bottom trim
    parts.append('<path d="M96 236 C140 242 260 240 330 236 L328 246 C270 252 150 253 104 248 Z" fill="#1b1f24"/>')
    if kind == 'open':
        # face opening edge + clear shield
        parts.append('<path d="M300 154 C280 157 268 175 266 204 L263 244" fill="none" stroke="#1b1f24" stroke-width="7" stroke-linecap="round"/>')
        if retro:
            parts.append('<path d="M262 92 C300 96 330 110 346 132 L352 140 C330 136 300 134 270 134 Z" fill="#6b4a2a"/>')  # peak
        else:
            parts.append('<path d="M262 96 C318 96 356 130 360 176 C361 196 356 214 346 226 L318 214 C330 190 326 150 300 132 C290 124 276 118 262 116 Z" fill="url(#smoke)" stroke="#5c6b7a" stroke-width="1.5"/>')
    else:
        # eye port and visor
        parts.append('<path d="M244 108 C296 100 338 124 346 162 L343 186 C300 184 262 178 238 168 C232 142 234 122 244 108 Z" fill="url(#dk)"/>')
        parts.append('<path d="M252 114 C292 110 322 124 334 146" fill="none" stroke="#fff" stroke-opacity=".35" stroke-width="5" stroke-linecap="round"/>')
        if dual:
            parts.append('<path d="M250 116 C292 110 330 130 338 160 L300 158 C276 152 258 144 246 136 Z" fill="#6b7a8c" opacity=".55"/>')
        # visor pivot and chin vent
        parts.append(f'<circle cx="238" cy="150" r="9" fill="#2a2f36"/><circle cx="238" cy="150" r="4" fill="{accent}"/>')
        parts.append('<rect x="318" y="205" width="22" height="8" rx="3" fill="#2a2f36"/><rect x="318" y="217" width="22" height="6" rx="3" fill="#2a2f36"/>')
        if kind == 'modular':
            parts.append('<path d="M236 168 C246 196 262 222 282 241" fill="none" stroke="#0e1216" stroke-width="3" opacity=".8"/>')
            parts.append(f'<circle cx="252" cy="196" r="7" fill="{accent}"/><circle cx="252" cy="196" r="3" fill="#0e1216"/>')
    # top vent
    parts.append('<rect x="250" y="56" width="30" height="10" rx="5" fill="#2a2f36" transform="rotate(14 265 61)"/>')
    # gloss highlight
    if not matte:
        parts.append('<path d="M110 120 C140 70 200 54 252 58 C210 66 160 86 126 128 Z" fill="url(#gl)"/>')
    else:
        parts.append('<path d="M110 120 C140 70 200 54 252 58 C210 66 160 86 126 128 Z" fill="#fff" opacity=".08"/>')
    if brand:
        parts.append(text(170, 196, brand, size=26, fill=accent if shell in ('#f4f5f7', '#e9ecef', '#fafafa', '#e5e7eb', '#f5e6c8') else '#ffffff',
                          extra='font-style="italic" letter-spacing="1"'))
    return wrap(''.join(parts))


HELMETS = {
    'Spyder Recon Full-Face Matte Black': ('full', dict(shell='#26292e', accent='#d32f2f', brand='SPYDER', matte=True)),
    'Gille GTS Full-Face Gloss White': ('full', dict(shell='#f4f5f7', accent='#1e5bd8', outline='#c9ced6', brand='GILLE')),
    'EVO GT-Pro Full-Face Dual Visor': ('full', dict(shell='#f2c200', accent='#16181b', brand='EVO', dual=True)),
    'LS2 FF353 Rapid Full-Face': ('full', dict(shell='#e9ecef', accent='#c62828', accent2='#16181b', outline='#c9ced6', brand='LS2')),
    'KYT NF-R Full-Face Track': ('full', dict(shell='#ff6d00', accent='#1a237e', accent2='#ffffff', brand='KYT')),
    'HJC i10 Full-Face Solid Black': ('full', dict(shell='#121417', accent='#121417', brand='HJC')),
    'AGV K1 S Full-Face': ('full', dict(shell='#fafafa', accent='#2e7d32', accent2='#c62828', outline='#c9ced6', brand='AGV')),
    'LS2 FF902 Scope Modular': ('modular', dict(shell='#6b7280', accent='#16181b', brand='LS2', dual=True)),
    'Gille 168 Modular Dual Visor': ('modular', dict(shell='#1f2937', accent='#2563eb', brand='GILLE', dual=True)),
    'EVO VXR-4 Modular': ('modular', dict(shell='#b91c1c', accent='#16181b', brand='EVO', dual=True)),
    'HJC i90 Modular': ('modular', dict(shell='#e5e7eb', accent='#374151', outline='#c9ced6', brand='HJC', dual=True)),
    'EVO RX-7 Open-Face': ('open', dict(shell='#1d4ed8', accent='#f8fafc', brand='EVO')),
    'Gille 135 Open-Face Retro': ('open', dict(shell='#f5e6c8', accent='#8b5a2b', outline='#d9c49c', brand='GILLE', retro=True)),
    'LS2 OF600 Copter Open-Face': ('open', dict(shell='#1c1f24', accent='#f59e0b', brand='LS2', matte=True)),
    'Spyder Wing Half-Face': ('open', dict(shell='#4b5563', accent='#ef4444', brand='SPYDER')),
}


# ---------------------------------------------------------------- gear
def gloves(main, accent, label=''):
    hand = (f'<path d="M150 250 L150 170 C150 160 156 150 166 150 L166 80 C166 70 182 70 182 80 L182 146 L190 146 L190 64 C190 54 206 54 206 64 '
            f'L206 146 L214 146 L214 70 C214 60 230 60 230 70 L230 150 L238 150 L238 92 C238 82 254 82 254 92 L254 186 C254 220 236 250 210 250 Z" fill="{main}"/>'
            f'<path d="M150 170 L120 140 C112 132 100 142 106 152 L150 210 Z" fill="{main}"/>'
            f'<rect x="146" y="226" width="112" height="28" rx="6" fill="{accent}"/>'
            f'<path d="M168 112 L250 112 L250 136 L168 136 Z" fill="{accent}" opacity=".85"/>'
            f'<g fill="#000" opacity=".18"><circle cx="180" cy="190" r="4"/><circle cx="196" cy="198" r="4"/><circle cx="212" cy="190" r="4"/><circle cx="228" cy="198" r="4"/><circle cx="188" cy="176" r="4"/><circle cx="220" cy="176" r="4"/></g>')
    return wrap(hand + (text(202, 246, label, 14, '#fff') if label else ''))


def jacket(main, accent):
    j = (f'<path d="M140 60 L180 48 C190 64 210 64 220 48 L260 60 L320 100 L340 210 L300 222 L284 150 L284 262 L116 262 L116 150 L100 222 L60 210 L80 100 Z" fill="{main}"/>'
         f'<path d="M200 66 L200 262" stroke="#0b0d10" stroke-width="4"/>'
         f'<path d="M80 100 L140 60 L150 140 L116 150 Z" fill="{accent}" opacity=".9"/><path d="M320 100 L260 60 L250 140 L284 150 Z" fill="{accent}" opacity=".9"/>'
         f'<g fill="#000" opacity=".22">' + ''.join(f'<circle cx="{x}" cy="{y}" r="3"/>' for x in range(130, 280, 14) for y in range(170, 250, 14) if abs(x - 200) > 8) + '</g>'
         f'<rect x="126" y="160" width="20" height="44" rx="6" fill="{accent}" opacity=".6"/><rect x="254" y="160" width="20" height="44" rx="6" fill="{accent}" opacity=".6"/>')
    return wrap(j)


def raincoat():
    return wrap('<path d="M120 60 L168 46 C180 62 220 62 232 46 L280 60 L318 140 L296 150 L282 120 L282 262 L118 262 L118 120 L104 150 L82 140 Z" fill="#2563eb"/>'
                '<path d="M168 46 C176 24 224 24 232 46 C220 56 180 56 168 46 Z" fill="#1d4ed8"/>'
                '<path d="M200 60 L200 262" stroke="#1e3a8a" stroke-width="4"/>'
                '<rect x="118" y="200" width="164" height="10" fill="#e5e7eb" opacity=".8"/>'
                '<path d="M300 170 L340 170 L352 268 L322 268 L320 210 L316 268 L288 268 Z" fill="#1e40af"/>'
                + text(200, 150, 'RAIN SUIT', 18, '#ffffff'))


def knee():
    one = lambda x: (f'<path d="M{x} 50 C{x+20} 40 {x+60} 40 {x+80} 50 L{x+86} 250 C{x+60} 262 {x+20} 262 {x-6} 250 Z" fill="#1f2937"/>'
                     f'<path d="M{x+8} 60 C{x+30} 48 {x+52} 48 {x+72} 60 L{x+72} 130 C{x+52} 146 {x+30} 146 {x+8} 130 Z" fill="#6b7280"/>'
                     f'<path d="M{x+10} 150 L{x+70} 150 L{x+72} 236 L{x+8} 236 Z" fill="#4b5563"/>'
                     f'<rect x="{x-8}" y="96" width="96" height="10" rx="4" fill="#ef4444"/><rect x="{x-8}" y="196" width="96" height="10" rx="4" fill="#ef4444"/>')
    return wrap(one(108) + one(214))


def balaclava():
    return wrap('<path d="M120 270 L120 150 C120 80 156 40 200 40 C244 40 280 80 280 150 L280 270 Z" fill="#111827"/>'
                '<path d="M150 118 C170 106 230 106 250 118 C256 132 250 146 240 150 C220 156 180 156 160 150 C150 146 144 132 150 118 Z" fill="#f1d3b5"/>'
                '<circle cx="178" cy="132" r="6" fill="#3b2a1a"/><circle cx="222" cy="132" r="6" fill="#3b2a1a"/>'
                '<g stroke="#374151" stroke-width="2">' + ''.join(f'<line x1="{x}" y1="180" x2="{x}" y2="262"/>' for x in range(140, 270, 12)) + '</g>')


def visor():
    return wrap('<path d="M60 170 C70 100 150 70 230 72 C300 74 344 110 350 150 C320 170 270 186 200 190 C140 194 90 190 60 170 Z" fill="url(#smoke)" stroke="#334155" stroke-width="3"/>'
                '<circle cx="78" cy="168" r="12" fill="#334155"/><circle cx="78" cy="168" r="5" fill="#94a3b8"/>'
                '<path d="M110 120 C160 92 240 88 300 110" fill="none" stroke="#fff" stroke-opacity=".6" stroke-width="6" stroke-linecap="round"/>'
                + text(210, 236, 'SMOKE VISOR', 16, '#334155'))


def intercom():
    return wrap('<rect x="120" y="80" width="170" height="120" rx="34" fill="#111827"/>'
                '<rect x="136" y="96" width="138" height="88" rx="24" fill="#1f2937"/>'
                '<circle cx="205" cy="140" r="30" fill="#374151"/><circle cx="205" cy="140" r="20" fill="#f97316"/>'
                '<path d="M199 128 L213 140 L199 152 M199 140 L213 128 L213 152 L199 140" fill="none" stroke="#fff" stroke-width="3"/>'
                '<rect x="90" y="214" width="230" height="8" rx="4" fill="#9ca3af"/><circle cx="90" cy="218" r="16" fill="#111827"/>'
                + text(205, 262, 'BT INTERCOM', 16, '#111827'))


def phone_holder():
    return wrap('<rect x="40" y="226" width="320" height="18" rx="9" fill="#9ca3af"/>'
                '<rect x="186" y="170" width="28" height="62" rx="8" fill="#111827"/>'
                '<rect x="142" y="40" width="116" height="150" rx="16" fill="#1f2937"/>'
                '<rect x="154" y="54" width="92" height="122" rx="8" fill="#60a5fa"/>'
                '<path d="M128 70 L142 70 L142 160 L128 160 Z M258 70 L272 70 L272 160 L258 160 Z" fill="#f97316"/>'
                '<rect x="176" y="30" width="48" height="14" rx="5" fill="#f97316"/>')


def disc_lock():
    return wrap('<path d="M110 150 C110 96 150 70 200 70 C250 70 290 96 290 150 L262 150 C262 112 236 96 200 96 C164 96 138 112 138 150 Z" fill="#9ca3af"/>'
                '<rect x="90" y="140" width="220" height="110" rx="20" fill="#facc15"/>'
                '<rect x="110" y="160" width="180" height="70" rx="12" fill="#eab308"/>'
                '<circle cx="200" cy="195" r="18" fill="#111827"/><rect x="196" y="186" width="8" height="18" rx="3" fill="#facc15"/>'
                + text(200, 278, 'ALARM DISC LOCK', 15, '#111827'))


# ---------------------------------------------------------------- oils & fluids
def bottle(cap, body, label_bg, lines, size_txt, small=False):
    if small:
        g = (f'<rect x="174" y="44" width="52" height="34" rx="6" fill="{cap}"/>'
             f'<path d="M158 80 L242 80 L250 100 L250 250 C250 260 242 266 232 266 L168 266 C158 266 150 260 150 250 L150 100 Z" fill="{body}"/>'
             f'<rect x="156" y="130" width="88" height="96" rx="6" fill="{label_bg}"/>')
        y, cx = 160, 200
    else:
        g = (f'<rect x="196" y="28" width="56" height="36" rx="6" fill="{cap}"/>'
             f'<path d="M190 64 L258 64 L262 84 L296 100 L300 250 C300 262 292 268 280 268 L132 268 C120 268 112 262 112 250 L112 120 C112 100 128 88 150 88 L190 84 Z" fill="{body}"/>'
             f'<path d="M270 110 L292 112 L292 220 L270 216 Z" fill="#fff" opacity=".25"/>'
             f'<rect x="122" y="118" width="148" height="122" rx="8" fill="{label_bg}"/>')
        y, cx = 152, 196
    for t, sz, col in lines:
        g += text(cx, y, t, sz, col)
        y += sz + 8
    g += text(cx, (226 if not small else 220), size_txt, 15 if not small else 12, lines[0][2])
    return wrap(g)


def spray(color, label):
    return wrap(f'<rect x="168" y="30" width="64" height="30" rx="8" fill="#e5e7eb"/><rect x="190" y="18" width="20" height="16" rx="3" fill="#111827"/>'
                f'<path d="M160 60 L240 60 L250 80 L250 262 L150 262 L150 80 Z" fill="{color}"/>'
                f'<rect x="150" y="110" width="100" height="110" fill="#111827"/>'
                + text(200, 150, label[0], 18, '#fff') + text(200, 176, label[1], 14, '#fbbf24') + text(200, 204, '400 ml', 13, '#e5e7eb'))


# ---------------------------------------------------------------- brakes & drive train
def brake_pad(plate, pad, label):
    one = lambda dx: (f'<path d="M{70+dx} 120 C{80+dx} 80 {150+dx} 64 {190+dx} 70 L{196+dx} 200 C{150+dx} 196 {100+dx} 204 {74+dx} 220 Z" fill="{plate}"/>'
                      f'<path d="M{84+dx} 126 C{94+dx} 96 {148+dx} 86 {182+dx} 90 L{186+dx} 186 C{146+dx} 184 {108+dx} 192 {88+dx} 204 Z" fill="{pad}"/>'
                      f'<circle cx="{110+dx}" cy="104" r="7" fill="#fff"/>')
    return wrap(one(0) + one(130) + text(200, 258, label, 18, '#111827'))


def brake_shoe():
    one = lambda dy, flip: (f'<path d="M80 {150+dy} A120 120 0 0 {flip} 320 {150+dy} L300 {150+dy} A100 100 0 0 {flip} 100 {150+dy} Z" fill="#9ca3af"/>'
                            f'<path d="M104 {150+dy} A96 96 0 0 {flip} 296 {150+dy} L284 {150+dy} A84 84 0 0 {flip} 116 {150+dy} Z" fill="#78350f"/>')
    return wrap(one(-8, 1) + one(8, 0) + '<path d="M196 30 L204 30 L204 270 L196 270 Z" fill="#fff"/>')


def chain(link, pin, label):
    g = ''
    for i, x in enumerate(range(40, 370, 36)):
        y = 150 + (10 if i % 2 else -10) * 0
        g += f'<rect x="{x}" y="{y-24}" width="46" height="48" rx="22" fill="{link if i % 2 else pin}"/>'
        g += f'<circle cx="{x+12}" cy="{y}" r="7" fill="#374151"/><circle cx="{x+34}" cy="{y}" r="7" fill="#374151"/>'
    return wrap(g + text(200, 240, label, 22, '#111827'))


def sprocket(teeth, color, label, r=100, cx=200, cy=145, hole=True):
    import math
    pts = []
    for i in range(teeth * 2):
        a = math.pi * 2 * i / (teeth * 2)
        rr = r if i % 2 == 0 else r - 14
        pts.append(f'{cx + rr * math.cos(a):.1f},{cy + rr * math.sin(a):.1f}')
    g = f'<polygon points="{" ".join(pts)}" fill="{color}"/>'
    if hole:
        g += f'<circle cx="{cx}" cy="{cy}" r="{r*0.42:.0f}" fill="#fff"/>'
        for i in range(6):
            a = math.pi * 2 * i / 6
            g += f'<circle cx="{cx + r*0.62*math.cos(a):.1f}" cy="{cy + r*0.62*math.sin(a):.1f}" r="{r*0.08:.1f}" fill="#fff"/>'
    if label:
        g += text(cx, cy + 8, label, 22, '#111827')
    return g


def belt(label):
    return wrap('<rect x="50" y="80" width="300" height="140" rx="70" fill="none" stroke="#1f2937" stroke-width="22"/>'
                '<rect x="50" y="80" width="300" height="140" rx="70" fill="none" stroke="#374151" stroke-width="8" stroke-dasharray="6 8"/>'
                + text(200, 158, label, 20, '#111827') + text(200, 182, 'CVT DRIVE BELT', 13, '#6b7280'))


def rollers():
    g = ''
    for i, (x, y) in enumerate([(130, 120), (200, 110), (270, 120), (130, 190), (200, 200), (270, 190)]):
        g += f'<rect x="{x-30}" y="{y-26}" width="60" height="52" rx="22" fill="#111827"/><ellipse cx="{x+22}" cy="{y}" rx="8" ry="22" fill="#6b7280"/>'
    return wrap(g + text(200, 262, '13 g x 6', 18, '#111827'))


# ---------------------------------------------------------------- engine & electrical
def spark_plug(iridium=False):
    tip = '#d4d4d8' if not iridium else '#a78bfa'
    return wrap(f'<rect x="176" y="20" width="48" height="26" rx="6" fill="#9ca3af"/>'
                f'<path d="M180 46 L220 46 L226 140 L174 140 Z" fill="#f8fafc" stroke="#cbd5e1" stroke-width="2"/>'
                f'<g stroke="#e2e8f0" stroke-width="3">' + ''.join(f'<line x1="180" y1="{y}" x2="220" y2="{y}"/>' for y in (70, 84, 98, 112)) + '</g>'
                f'<polygon points="164,140 236,140 244,160 236,180 164,180 156,160" fill="#9ca3af"/>'
                f'<rect x="178" y="180" width="44" height="60" fill="#d4d4d8"/>'
                f'<g stroke="#94a3b8" stroke-width="3">' + ''.join(f'<line x1="178" y1="{y}" x2="222" y2="{y+6}"/>' for y in range(186, 236, 9)) + '</g>'
                f'<rect x="196" y="240" width="8" height="16" fill="{tip}"/><path d="M204 256 L214 256 L214 266 L200 266" fill="none" stroke="#6b7280" stroke-width="4"/>'
                + text(110, 100, 'NGK', 28, '#1d4ed8') + (text(110, 128, 'IRIDIUM', 15, '#7c3aed') if iridium else ''))


def air_filter():
    g = '<rect x="80" y="70" width="240" height="170" rx="16" fill="#111827"/><rect x="96" y="86" width="208" height="138" rx="8" fill="#f8fafc"/>'
    g += '<g stroke="#d1d5db" stroke-width="5">' + ''.join(f'<line x1="{x}" y1="90" x2="{x}" y2="220"/>' for x in range(106, 300, 12)) + '</g>'
    return wrap(g + text(200, 278, 'AIR FILTER', 16, '#111827'))


def oil_filter():
    return wrap('<rect x="130" y="60" width="140" height="180" rx="18" fill="#1d4ed8"/><rect x="130" y="60" width="140" height="26" rx="10" fill="#111827"/>'
                '<rect x="150" y="110" width="100" height="70" rx="6" fill="#f8fafc"/>' + text(200, 152, 'OIL', 22, '#1d4ed8') + text(200, 172, 'FILTER', 13, '#111827')
                + '<path d="M140 210 L260 210" stroke="#fff" stroke-opacity=".3" stroke-width="6"/>')


def battery(case, label, sub):
    return wrap(f'<rect x="90" y="80" width="220" height="170" rx="10" fill="{case}"/><rect x="90" y="80" width="220" height="30" rx="8" fill="#111827"/>'
                f'<rect x="118" y="62" width="30" height="22" rx="4" fill="#dc2626"/><rect x="252" y="62" width="30" height="22" rx="4" fill="#111827"/>'
                f'<rect x="106" y="126" width="188" height="96" rx="6" fill="#ffffff" opacity=".92"/>'
                + text(200, 166, label, 26, case if case not in ('#e5e7eb',) else '#111827') + text(200, 196, sub, 15, '#111827') + text(200, 214, '12V', 13, '#6b7280'))


def led_bulb():
    return wrap('<rect x="160" y="210" width="80" height="40" rx="8" fill="#9ca3af"/>'
                '<g fill="#374151">' + ''.join(f'<rect x="{x}" y="250" width="10" height="22"/>' for x in (170, 195, 220)) + '</g>'
                '<rect x="176" y="70" width="48" height="140" rx="10" fill="#e5e7eb"/>'
                '<rect x="184" y="90" width="12" height="40" rx="2" fill="#facc15"/><rect x="204" y="90" width="12" height="40" rx="2" fill="#facc15"/>'
                '<g stroke="#fde047" stroke-width="6" stroke-linecap="round" opacity=".85"><line x1="140" y1="80" x2="110" y2="60"/><line x1="260" y1="80" x2="290" y2="60"/>'
                '<line x1="136" y1="120" x2="100" y2="120"/><line x1="264" y1="120" x2="300" y2="120"/></g>'
                + text(110, 200, 'H4 LED', 18, '#111827'))


# ---------------------------------------------------------------- tires
def tire(brand, size, accent='#facc15'):
    import math
    g = '<circle cx="200" cy="145" r="118" fill="#1a1a1a"/>'
    for i in range(36):
        a = math.pi * 2 * i / 36
        x1, y1 = 200 + 104 * math.cos(a), 145 + 104 * math.sin(a)
        x2, y2 = 200 + 118 * math.cos(a + .06), 145 + 118 * math.sin(a + .06)
        g += f'<line x1="{x1:.1f}" y1="{y1:.1f}" x2="{x2:.1f}" y2="{y2:.1f}" stroke="#3f3f46" stroke-width="5"/>'
    g += '<circle cx="200" cy="145" r="72" fill="#d4d4d8"/><circle cx="200" cy="145" r="58" fill="#f4f4f5"/><circle cx="200" cy="145" r="14" fill="#a1a1aa"/>'
    g += f'<path id="arc" d="M110 145 A90 90 0 0 1 290 145" fill="none"/>'
    g += f'<text font-family="Arial, Helvetica, sans-serif" font-size="20" font-weight="800" fill="{accent}" letter-spacing="2"><textPath href="#arc" startOffset="50%" text-anchor="middle">{esc(brand)}</textPath></text>'
    g += text(200, 290, size, 16, '#111827')
    return wrap(g, shadow=False)


def tube():
    return wrap('<circle cx="200" cy="145" r="110" fill="none" stroke="#27272a" stroke-width="34"/><circle cx="200" cy="145" r="110" fill="none" stroke="#52525b" stroke-width="6" stroke-dasharray="2 14"/>'
                '<rect x="194" y="236" width="12" height="34" rx="4" fill="#a1a1aa"/>' + text(200, 152, '2.75-17', 22, '#111827'), shadow=False)


# ---------------------------------------------------------------- services
def service(label, icon_color='#15803d'):
    wrench = (f'<g transform="translate(200 120) rotate(-40)"><rect x="-12" y="-10" width="24" height="120" rx="10" fill="{icon_color}"/>'
              f'<path d="M-34 -40 C-34 -70 34 -70 34 -40 L34 -20 L14 -20 L14 -50 L-14 -50 L-14 -20 L-34 -20 Z" fill="{icon_color}"/></g>'
              f'<circle cx="200" cy="120" r="96" fill="none" stroke="{icon_color}" stroke-width="6" opacity=".25"/>')
    return wrap(wrench + text(200, 264, label.upper(), 20, '#111827'), bg='#f3f7f4', shadow=False)


# ---------------------------------------------------------------- catalog -> picture
def picture_for(name):
    base = re.sub(r' - (S|M|L|XL|XXL)$', '', name)
    if base in HELMETS:
        kind, kw = HELMETS[base]
        return 'helmet-' + slug(base), helmet(kind, **kw)
    table = {
        'Riding Gloves Full-Finger Mesh': lambda: gloves('#1f2937', '#ef4444', 'PROBIKER'),
        'Komine GK-162 Protect Mesh Gloves': lambda: gloves('#111827', '#9ca3af', 'KOMINE'),
        'Mesh Riding Jacket CE Armor': lambda: jacket('#1f2937', '#f97316'),
        'Rain Suit Jacket + Pants': raincoat,
        'Knee & Shin Guard': knee,
        'Balaclava Face Mask': balaclava,
        'Helmet Visor Smoke (universal)': visor,
        'Bluetooth Helmet Intercom': intercom,
        'Phone Holder Handlebar Mount': phone_holder,
        'Disc Brake Lock with Alarm': disc_lock,
        'Motul 3100 Gold 4T 10W-40 1L': lambda: bottle('#111827', '#c8102e', '#111827', [('MOTUL', 26, '#ffffff'), ('3100 GOLD 4T', 14, '#fbbf24'), ('10W-40', 18, '#ffffff')], '1 L'),
        'Shell Advance AX7 10W-40 1L': lambda: bottle('#dc2626', '#facc15', '#dc2626', [('SHELL', 26, '#ffffff'), ('ADVANCE AX7', 14, '#fde047'), ('10W-40', 18, '#ffffff')], '1 L'),
        'Petron Sprint 4T 20W-40 0.8L': lambda: bottle('#dc2626', '#1d4ed8', '#ffffff', [('PETRON', 24, '#1d4ed8'), ('SPRINT 4T', 15, '#dc2626'), ('20W-40', 18, '#1d4ed8')], '0.8 L'),
        'Yamalube Scooter Oil 0.8L': lambda: bottle('#1e3a8a', '#e5e7eb', '#1e40af', [('YAMALUBE', 20, '#ffffff'), ('SCOOTER', 15, '#bfdbfe'), ('10W-40', 18, '#ffffff')], '0.8 L'),
        'Castrol Power1 Scooter 10W-40 0.8L': lambda: bottle('#dc2626', '#15803d', '#ffffff', [('CASTROL', 22, '#15803d'), ('POWER1', 16, '#dc2626'), ('10W-40', 18, '#15803d')], '0.8 L'),
        'Scooter Gear Oil 120ml': lambda: bottle('#111827', '#c8102e', '#111827', [('GEAR', 16, '#ffffff'), ('OIL', 16, '#fbbf24')], '120 ml', small=True),
        'Brake Fluid DOT 4 250ml': lambda: bottle('#111827', '#f8fafc', '#1d4ed8', [('DOT 4', 20, '#ffffff'), ('BRAKE', 12, '#bfdbfe')], '250 ml', small=True),
        'Chain Lube Spray 400ml': lambda: spray('#c8102e', ('CHAIN', 'LUBE')),
        'Radiator Coolant 1L': lambda: bottle('#1e3a8a', '#22c55e', '#ffffff', [('COOLANT', 20, '#15803d'), ('RADIATOR', 14, '#1e3a8a'), ('READY', 14, '#15803d')], '1 L'),
        'Brake Pad Front - Honda Click 125/150': lambda: brake_pad('#9ca3af', '#374151', 'CLICK 125/150'),
        'Brake Pad Front - Yamaha NMAX/Aerox': lambda: brake_pad('#9ca3af', '#7c2d12', 'NMAX / AEROX'),
        'Brake Pad Front - Yamaha Mio i125': lambda: brake_pad('#9ca3af', '#374151', 'MIO i125'),
        'Brake Pad Front - Suzuki Raider 150': lambda: brake_pad('#dc2626', '#1f2937', 'RAIDER 150'),
        'Brake Shoe Rear - Honda Wave/XRM': brake_shoe,
        'DID 428 Chain 120L Gold': lambda: chain('#d4a017', '#9ca3af', '428 x 120L GOLD'),
        'RK 428 Chain 120L Standard': lambda: chain('#6b7280', '#9ca3af', '428 x 120L'),
        'Chain & Sprocket Set - Honda XRM 125': lambda: wrap(sprocket(36, '#9ca3af', '', r=90, cx=150, cy=140) + sprocket(14, '#6b7280', '', r=44, cx=300, cy=140, hole=False)
                                                              + '<path d="M150 50 L300 96 M150 230 L300 184" stroke="#374151" stroke-width="12"/>' + text(200, 278, 'CHAIN + SPROCKET SET', 16, '#111827')),
        'Rear Sprocket 428-41T': lambda: wrap(sprocket(41, '#9ca3af', '41T')),
        'Front Sprocket 428-14T': lambda: wrap(sprocket(14, '#6b7280', '14T', r=80)),
        'CVT Drive Belt - Honda Click 125': lambda: belt('CLICK 125'),
        'CVT Drive Belt - Yamaha NMAX 155': lambda: belt('NMAX 155'),
        'Flyball Roller Set 13g': rollers,
        'NGK Spark Plug CPR8EA-9': lambda: spark_plug(False),
        'NGK Iridium Spark Plug CR8EIX': lambda: spark_plug(True),
        'Air Filter - Yamaha NMAX 155': air_filter,
        'Air Filter - Honda Click 125/150': air_filter,
        'Oil Filter - Suzuki Raider/Smash': oil_filter,
        'Motolite MF 5L Battery 12V': lambda: battery('#1d4ed8', 'MOTOLITE', 'MF 5L'),
        'Yuasa YTZ5S Battery 12V': lambda: battery('#dc2626', 'YUASA', 'YTZ5S'),
        'Outdo YTX7A-BS Battery 12V': lambda: battery('#111827', 'OUTDO', 'YTX7A-BS'),
        'LED Headlight Bulb H4': led_bulb,
        'IRC Tubeless Tire 80/90-14': lambda: tire('IRC', '80/90-14 TUBELESS'),
        'IRC Tubeless Tire 90/90-14': lambda: tire('IRC', '90/90-14 TUBELESS'),
        'Maxxis Victra Tire 110/70-13': lambda: tire('MAXXIS', '110/70-13'),
        'Pirelli Diablo Rosso Scooter 130/70-13': lambda: tire('PIRELLI', '130/70-13', '#facc15'),
        'Michelin City Grip 2 120/70-12': lambda: tire('MICHELIN', '120/70-12', '#ffffff'),
        'Corsa Platinum Tire 70/90-17': lambda: tire('CORSA', '70/90-17', '#e5e7eb'),
        'Inner Tube 2.75-17': tube,
        'Tire Sealant 350ml': lambda: spray('#15803d', ('TIRE', 'SEALANT')),
        'Oil Change Labor': lambda: service('Oil change'),
        'Tire Mounting & Balancing': lambda: service('Tire mounting'),
        'CVT Cleaning': lambda: service('CVT cleaning'),
        'Brake Pad Installation': lambda: service('Brake service'),
        'Chain Adjust & Lube': lambda: service('Chain adjust'),
    }
    if base not in table:
        return None, None
    return slug(base), table[base]()


def slug(s):
    return re.sub(r'[^a-z0-9]+', '-', s.lower()).strip('-')


def item_names():
    """Item names straight from the sample catalog in app/Services/Seeder.php (helmets expanded per size)."""
    src = open(os.path.join(os.path.dirname(__file__), '..', '..', '..', 'app', 'Services', 'Seeder.php')).read()
    body = src[src.index('private static function motoparts()'):src.index('private static function salesHistory(')]
    names = []
    for model, sizes in re.findall(r"\['([^']+)', '[^']+', '(?:full|modular|open)', [\d.]+, [\d.]+, \[([^\]]+)\]\]", body):
        names += [f'{model} - {sz}' for sz in re.findall(r"'(\w+)' =>", sizes)]
    names += re.findall(r"\['name' => '([^']+)'", body)
    return names


def main():
    os.makedirs(SVG_DIR, exist_ok=True)
    os.makedirs(OUT, exist_ok=True)
    mapping, written = {}, set()
    missing = []
    for name in item_names():
        key, svg = picture_for(name.replace("\\'", "'"))
        if not key:
            missing.append(name)
            continue
        mapping[name] = key + '.webp'
        if key not in written:
            with open(os.path.join(SVG_DIR, key + '.svg'), 'w') as f:
                f.write(svg)
            written.add(key)
    with open(os.path.join(OUT, 'map.json'), 'w') as f:
        json.dump(mapping, f, indent=1, ensure_ascii=False)
    print(f'{len(mapping)} items, {len(written)} pictures' + (f'; no picture for: {missing}' if missing else ''))


if __name__ == '__main__':
    main()
