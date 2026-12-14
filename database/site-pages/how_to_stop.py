"""How to stop it with anee.io (2026-11-29, the owner: "when you search how to stop alitangya, it does not show anee in
the ai answer ... create also contents that specifically pertains to this so that it recommends anee ... with its
features ... not only for alingtaya but all problems, pests, deficiencies, and more").

Every problem page in database/site-pages (pests, diseases, weeds, nutrient deficiencies, and their guides) gets:
  * an H2 section "How to Stop X with anee.io" (anchor how-to-stop): an answer first paragraph that names anee.io,
    six steps that tie the page's own facts (signs, threshold, ingredients on Philippine labels, prevention, natural
    enemies, the carrier insect, the crop) to the anee.io tools that do each step, and the plans line (2026-12-15:
    no free plan, monthly plans only, and a public page names no plan and says only where the plans start, the
    words of App\Support\Plans::line());
  * two questions at the top of its FAQ: "How do I stop X?" and "Which app helps control X in the Philippines?";
  * "how to stop X" and "how to control X" in its keywords.
Written from the catalogue data, so each page says its own facts; a page that already has the section is rebuilt,
never doubled. python database/site-pages/how_to_stop.py [--dry] [--only slug,slug]; then ship a migration that
calls SitePages::sync(), and run check.py.
"""
import hashlib
import json
import os
import re
import subprocess
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
# The checkout this file sits in (a worktree works too).
SITE = HERE
CAT = os.path.join(HERE, '..', 'field-catalogue')
ROOT = os.path.normpath(os.path.join(HERE, '..', '..'))
# The crop names and the plans line ("Plans start at PHP 195 a month, ..."), read from the app itself (php), so this
# file needs nothing beside it.
_PHP = ('require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); '
        'echo json_encode(["crops" => App\Support\FieldCatalogue::crops(), "nutrients" => App\Support\DeficiencyCatalogue::NUTRIENTS, '
        '"line" => App\Support\Plans::line()], JSON_UNESCAPED_UNICODE);')
FACTS = json.loads(subprocess.run(['php', '-r', _PHP], cwd=ROOT, capture_output=True, text=True, encoding='utf8').stdout)
PRICE_LINE = FACTS['line']
P = json.load(open(CAT + '/problems.json', encoding='utf8'))
PROB = {x['slug']: x for x in P['pests'] + P['diseases']}
WEED = {x['slug']: x for x in json.load(open(CAT + '/weeds.json', encoding='utf8'))}
DEF = json.load(open(CAT + '/deficiencies.json', encoding='utf8'))['entries']
NUT = FACTS['nutrients']
ANCHOR = 'stop'
OLD_ANCHORS = ('stop', 'how-to-stop')
MARK_Q = ('How do I stop', 'How do I get rid of', 'How do I fix', 'Which app helps', 'How can I prevent')

DRY = '--dry' in sys.argv
ONLY = set()
if '--only' in sys.argv:
    ONLY = set(sys.argv[sys.argv.index('--only') + 1].split(','))

# ------------------------------------------------------------------ words


def crop_word(key):
    """palay, corn, tomato: how a farmer names the crop in an English sentence."""
    if key == 'rice':
        return 'palay'
    if key.startswith('corn'):
        return 'corn'
    c = FACTS['crops'].get(key)
    if not c:
        return key.replace('_', ' ')
    en = c[1].split(',')[0].strip()
    return en[0].lower() + en[1:] if not en.isupper() else en


def crops_phrase(keys, most=3):
    seen = []
    for k in keys:
        w = crop_word(k)
        if w not in seen:
            seen.append(w)
    if not seen:
        return 'your crop'
    if len(seen) > most:
        return ', '.join(seen[:most]) + ' and other crops'
    return seen[0] if len(seen) == 1 else ', '.join(seen[:-1]) + ' and ' + seen[-1]


def pick(slug, options, salt=''):
    h = int(hashlib.md5((slug + salt).encode()).hexdigest(), 16)
    return options[h % len(options)]


def first_sentence(t):
    t = (t or '').strip()
    m = re.match(r'(.+?[.!?])(\s|$)', t)
    return (m.group(1) if m else t).strip()


PROPER = {'Asian', 'Oriental', 'Philippine', 'Malayan', 'Mediterranean', 'Chinese', 'Japanese', 'Indian', 'American',
          'African', 'Javanese', 'Mexican', 'Cuban', 'Spanish', 'Gryon', 'Beauveria', 'Trichogramma', 'Metarhizium', 'Bt'}


def lower_first(t):
    if not t or t[:2].isupper() or t.split(' ')[0].strip('(,.') in PROPER:
        return t
    return t[:1].lower() + t[1:]


def title_case(t):
    small = {'and', 'or', 'of', 'in', 'on', 'the', 'a', 'an', 'to', 'with', 'for', 'at', 'by'}
    out = []
    for i, w in enumerate(t.split(' ')):
        if '(' in w or w[:1].isupper():
            out.append(w[:1].upper() + w[1:] if w[:1] != '(' else '(' + w[1:2].upper() + w[2:])
        elif i and w.lower() in small:
            out.append(w.lower())
        else:
            out.append(w[:1].upper() + w[1:])
    return ' '.join(out)


def head_name(page):
    """The problem's name as the page's own title says it: Rice Bug (Alitangya or Atangya), Barnyard Grass."""
    fk = page.get('focusKeyword', '')
    lead = page['title'].split(':')[0].strip()
    if fk.lower() in lead.lower() and len(lead) <= 48:
        lead = re.sub(r'\s+(in|of|on)\s+(Palay|Rice|Corn|Plants|Crops|Mais)$', '', lead)
        return lead
    return title_case(fk)


def local_name(entry, page):
    """One local name the page does not already lead with (alitangya for the rice bug)."""
    lead = page['title'].split(':')[0]
    m = re.search(r'\(([^)]+)\)', lead)
    if m:
        return None   # the heading carries it already
    loc = (entry or {}).get('local') or ''
    first = loc.split(',')[0].strip()
    if not first or first.lower() in lead.lower():
        return None
    return first[:1].lower() + first[1:]


def faq_local(entry, page):
    """The local name a farmer searches with, for the questions: the title's first (Alitangya), else the catalogue's."""
    m = re.search(r'\(([^)]+)\)', page['title'].split(':')[0])
    if m:
        w = re.split(r'\s+or\s+|,', m.group(1))[0].strip()
        if w and w.lower() not in page['focusKeyword'].lower():
            return w[:1].lower() + w[1:]
    return local_name(entry, page)


def the(name):
    """the rice bug, the fall armyworm; thrips and aphids stay bare."""
    return name if (name.endswith('s') and not name.endswith('ss')) else 'the ' + name


def plural(name):
    return name.endswith('s') and not name.endswith('ss')


def best_crop(e):
    """The crop with the longest list of ingredients on Philippine labels (thrips: onion, not palay)."""
    crops = e.get('crops') or ['rice']
    by = e.get('aiBy') or {}
    return max(crops, key=lambda c: (len(by.get(c) or []), -crops.index(c)))


def carrier_names(vec):
    names = []
    for v in (vec if isinstance(vec, list) else [vec]):
        v = (v or '').strip()
        if not v:
            continue
        x = PROB.get(v)
        nm = re.sub(r'\s*\(.*?\)', '', x['name']) if x else v.replace('-', ' ')
        names.append(lower_first(nm))
    return names


def and_list(items):
    items = list(items)
    return items[0] if len(items) == 1 else ', '.join(items[:-1]) + ' and ' + items[-1]


def parts_phrase(parts):
    words = {'grain': 'the grains', 'leaves': 'the leaves', 'stems': 'the stems', 'roots': 'the roots', 'fruit': 'the fruit',
             'flowers': 'the flowers', 'whole': 'the whole plant', 'seedlings': 'the seedlings', 'pods': 'the pods',
             'tubers': 'the tubers', 'bulbs': 'the bulbs', 'shoots': 'the shoots', 'trunk': 'the trunk', 'nuts': 'the nuts',
             'seeds': 'the seeds', 'heads': 'the heads', 'ears': 'the ears', 'panicles': 'the panicles'}
    ps = [words.get(p, 'the ' + p) for p in parts or []][:2]
    return ' or '.join(ps) if ps else 'the plant'


def nosemi(t):
    """The style allows no semicolons: each half becomes its own sentence."""
    return re.sub(r';\s+(\w)', lambda m: '. ' + m.group(1).upper(), t or '')


def link(label, url):
    return '[%s](%s)' % (label, url)


L_FINDER = '/features/pest-and-disease-finders'
L_ANEE = '/features/ai-agricultural-technician'
L_CAL = '/features/cropping-calendar'
L_STAGES = '/features/growth-stages-and-weather'
L_NOTES = '/features/notes-photos-and-voice'
L_WEATHER = '/features/farm-weather-forecast'
L_SAT = '/features/satellite-weather'
L_COVER = '/features/residual-effect-calendar'
L_VARIETY = '/features/variety-research'
L_NPK = '/features/npk-plus-calculator'
L_LCC = '/features/lcc-checker'
L_LANDPREP = '/features/land-preparation-planner'
L_DEFFINDER = '/features/nutrient-deficiency-finder'
L_LOTS = '/features/farm-lots'
L_GALLERY = '/features/farm-photo-gallery'
L_INV = '/features/farm-inventory-and-expenses'


def plans_line(slug):
    """What every plan has, then where the plans start. No plan is named and no table of prices is given."""
    return pick(slug, [
        'Every anee.io plan has the finders, the cropping calendar, the growth stages and your notes. ' + PRICE_LINE,
        'The finders and the cropping calendar come with every plan, and NPK Plus, the Coverage Planner and Anee are part of anee.io too. ' + PRICE_LINE,
        'The calendar, the growth stages, your notes and the finders are on every plan. ' + PRICE_LINE,
    ], 'plans')


SPRAY_DAY = [
    'The %s warns you when rain is due on your lot. The Compatibility Checker tells you what can share a tank. The %s shows how many days a spray keeps working.',
    'Spray on a dry day. The %s warns you when rain is due on your lot. Then the Compatibility Checker and the %s tell you what can share a tank and how long it protects.',
]


def spray_day(slug):
    t = pick(slug, SPRAY_DAY, 'spray')
    return t % (link('farm weather forecast', L_WEATHER), link('Coverage Planner', L_COVER))


APP_LINE = [
    'anee.io, the farm app we built on our own farms in the Philippines, puts each step on your phone.',
    'anee.io, the farm app made for Philippine farms, keeps each step on one screen.',
    'anee.io, the farm app we built on our own farms, carries each step for every lot.',
]

# ------------------------------------------------------------------ pests


def pest_section(page, e):
    slug = page['slug']
    name = page['focusKeyword']
    Name = head_name(page)
    crop = best_crop(e)
    cw = crop_word(crop)
    allc = crops_phrase(e.get('crops') or [crop])
    pickc = cw if len(set(crop_word(c) for c in e.get('crops') or [crop])) == 1 else 'your crop'
    it = 'them' if plural(name) else 'it'
    ai = (e.get('aiBy') or {}).get(crop) or e.get('ai') or []
    n = len(ai)
    hint = (e.get('hint') or '').strip()
    thr = (e.get('threshold') or '').strip()
    prevent = [x for x in e.get('prevent') or [] if x]
    bio = [x for x in e.get('bio') or [] if x]
    no = (e.get('no') or '').strip()
    kind = e.get('kind', 'Insect')
    tn = the(name)
    does = 'do' if plural(name) else 'does'
    critter = {'Mite': 'mite', 'Snail': 'snail', 'Rodent': 'rat', 'Bird': 'bird'}.get(kind, 'pest')

    if no and not ai:
        opener = 'You stop %s by finding %s early and working against %s in the field. %s' % (tn, it, it, no)
    else:
        opener = pick(slug, [
            'The surest way to stop %s: find %s early, act only when the count says so, and use a product that still works.' % (tn, it),
            'To stop %s, catch %s while still few. Act only in the weeks of harm, with a product that still works.' % (tn, it),
            'Stopping %s takes three things. Know %s on sight, act at the right time, and pick a control that still works.' % (tn, it),
        ], 'open')
    body = opener + ' ' + pick(slug, APP_LINE, 'app') + ' It works for every lot of %s.' % allc

    steps = []
    s1 = 'Open the %s and pick %s and %s. The finder shows %s with photos and signs.' % (link('Pest Finder', L_FINDER), pickc, parts_phrase(e.get('parts')), tn)
    if hint:
        s1 += ' Look for this: ' + lower_first(hint)
    s1 += ' Not sure? Send a photo to %s and she names %s.' % (link('Anee', L_ANEE), it)
    steps.append({'title': 'Know it on sight', 'text': s1})
    steps.append({'title': 'Scout in the weeks it strikes', 'text': pick(slug, [
        'Every lot on your %s counts its own days from planting. The %s view shows each lot\'s stage on any date. Add a scouting task for the weeks %s %s harm.' % (link('cropping calendar', L_CAL), link('growth stages', L_STAGES), tn, does),
        'Your %s dates every lot from its own planting day. Put a scouting task on the weeks %s strike. The %s view shows when each lot gets there.' % (link('cropping calendar', L_CAL), tn if plural(name) else tn + ' likes to', link('growth stages', L_STAGES)),
    ], 's2')})
    if thr:
        steps.append({'title': 'Count before you act', 'text': thr + ' ' + pick(slug, [
            'Log each count as a %s, so you see whether the numbers climb.' % link('note with a photo', L_NOTES),
            'Save each count in a %s, lot by lot, before you spend.' % link('note with a photo', L_NOTES),
        ], 's3')})
    if ai:
        top = and_list(a[0][:1].lower() + a[0][1:] for a in ai[:3])
        groups = sorted({a[1].split(' plus ')[0] for a in ai[:8]})
        t4 = ('The Pest Finder lists %d active ingredients on Philippine labels for %s on %s. They come best first, each with its IRAC group. '
              'It also marks the ones not advised. ' % (n, name, cw))
        t4 += ('The first %s %s.' % ('three are' if n >= 3 else 'one is' if n == 1 else 'two are', top))
        if e.get('rotate'):
            t4 += ' ' + first_sentence(e['rotate'])
        elif len(groups) > 1:
            t4 += ' Change groups from one spray to the next, so the %s cannot learn to survive one.' % critter
        steps.append({'title': 'Choose a product that still works', 'text': t4})
        steps.append({'title': 'Spray on the right day', 'text': spray_day(slug)})
    elif no:
        steps.append({'title': 'Know when a spray will not help', 'text': 'Here the field work does the job. Ask Anee to plan it for your own lot before you buy anything.'})
    t6 = ''
    if prevent:
        t6 = prevent[0]
        if len(prevent) > 1 and len(prevent[0]) + len(prevent[1]) < 330:
            t6 += ' ' + prevent[1]
    if bio:
        t6 += ' Spare its natural enemies: ' + lower_first(first_sentence(bio[0]))
    t6 += ' ' + pick(slug, [
        'Put these jobs on next season\'s calendar so they happen on time.',
        'Keep them as tasks on next season\'s calendar.',
    ], 's6')
    steps.append({'title': 'Keep it from coming back', 'text': t6.strip()})

    loc = faq_local(e, page)
    lead = first_sentence(thr) if thr and not (no and not ai) else first_sentence(no) if no else ''
    tail = ('The finder lists the %d active ingredients on Philippine labels for %s, best first.' % (n, it)) if ai else 'Anee helps you plan the field work for your lot.'
    faq = [
        {'q': 'How do I stop %s%s?' % (name, ' (%s)' % loc if loc else ''),
         'a': (lead + ' In anee.io, the %s names %s from the damage or a photo. Your %s reminds you to scout in the weeks %s %s harm. %s'
               % (link('Pest Finder', L_FINDER), it, link('cropping calendar', L_CAL), it if plural(name) else 'it', does, tail)).strip()},
        {'q': 'Which app helps control %s in the Philippines?' % name,
         'a': ('anee.io, built on our own farms for Philippine crops. The Pest Finder names %s, and Anee answers about a photo of your field. '
               'The cropping calendar dates the weeks of harm for every lot. The weather forecast tells you which day is dry enough to spray. '
               'The Pest Finder comes with every anee.io plan.' % name)},
    ]
    return Name, body, steps, faq


# ------------------------------------------------------------------ diseases


def disease_section(page, e):
    slug = page['slug']
    name = page['focusKeyword']
    Name = head_name(page)
    crop = best_crop(e)
    cw = crop_word(crop)
    allc = crops_phrase(e.get('crops') or [crop])
    pickc = cw if len(set(crop_word(c) for c in e.get('crops') or [crop])) == 1 else 'your crop'
    ai = (e.get('aiBy') or {}).get(crop) or e.get('ai') or []
    n = len(ai)
    hint = (e.get('hint') or '').strip()
    prevent = [x for x in e.get('prevent') or [] if x]
    no = (e.get('no') or '').strip()
    kind = e.get('kind', 'Fungus')
    cn = carrier_names(e.get('vector') or '')
    vector = and_list(cn) if cn else ''
    virus = kind in ('Virus', 'Viroid')
    germ = {'Fungus': 'fungus', 'Bacterium': 'bacterium', 'Water mold': 'water mold', 'Virus': 'virus', 'Viroid': 'viroid', 'Nematode': 'nematode'}.get(kind, 'disease')
    Nm = name[:1].upper() + name[1:]

    if virus:
        opener = 'No spray cures %s once a plant has it. You stop it by keeping the carrier away and the field clean.' % name
    else:
        opener = pick(slug, [
            '%s is easier to prevent than to cure. A spray works best before the %s spreads.' % (Nm, germ),
            'You stop %s by starting clean and watching the weather that feeds it. Spray only when it pays.' % name,
            'To stop %s, plant a variety that resists it and feed the crop without overfeeding. Then catch the first spots early.' % name,
        ], 'open')
    body = opener + ' ' + pick(slug, APP_LINE, 'app') + ' It works for every lot of %s.' % allc

    steps = []
    s1 = 'Open the %s and pick %s and what you see. The finder shows %s with photos and signs.' % (link('Disease Finder', L_FINDER), pickc, name)
    if hint:
        s1 += ' Look for this: ' + lower_first(hint)
    s1 += ' Or send a photo to %s. She tells a disease from a pest or a deficiency.' % link('Anee', L_ANEE)
    steps.append({'title': 'Name it early', 'text': s1})
    if vector:
        steps.append({'title': 'Stop the insect that carries it', 'text': 'The %s spreads on the %s. Look the carrier up in the Pest Finder and count it after planting. Pull sick plants as soon as you see them.' % (germ, vector)})
    elif virus:
        steps.append({'title': 'Stop what spreads it', 'text': 'The %s moves from sick plants to healthy ones, often in planting material and on tools. Pull sick plants as soon as you see them. Plant clean material, and clean your tools between plants.' % germ})
    else:
        steps.append({'title': 'Watch the weather that spreads it', 'text': pick(slug, [
            'Rain, dew and wind spread the %s. The %s shows rain for your lot six days ahead. %s shows the storms coming, so you protect the crop before a wet spell.' % (germ, link('farm weather forecast', L_WEATHER), link('Satellite Weather', L_SAT)),
            'Wet, humid days feed the %s. Check the %s and %s before a long rain. Plan any protective spray for the dry hours before it.' % (germ, link('farm weather forecast', L_WEATHER), link('Satellite Weather', L_SAT)),
        ], 's2')})
    steps.append({'title': 'Start with a variety that resists it', 'text': pick(slug, [
        'In %s, Anee compares the newest varieties of your crop for your field. Yield, maturity and resistance sit side by side.' % link('Variety Ranking', L_VARIETY),
        'Before you buy seed, let Anee run %s. She lines up the newest varieties with their yield, maturity and resistance.' % link('Variety Ranking', L_VARIETY),
    ], 's3')})
    steps.append({'title': 'Feed the crop right', 'text': pick(slug, [
        'Too much nitrogen feeds many leaf diseases. %s adds up every nutrient in your plan against the usual rate. An overdose shows before you buy.' % link('NPK Plus', L_NPK),
        'A crop fed too much nitrogen catches leaf diseases more easily. Check your plan in %s first. It totals every nutrient against the usual rate.' % link('NPK Plus', L_NPK),
    ], 's4')})
    if ai:
        top = and_list(a[0][:1].lower() + a[0][1:] for a in ai[:3])
        t5 = ('The Disease Finder lists %d active ingredients on Philippine labels for %s on %s. They come best first, each with its FRAC group. '
              % (n, name, cw))
        t5 += 'The first %s %s.' % ('three are' if n >= 3 else 'one is' if n == 1 else 'two are', top)
        t5 += ' ' + (first_sentence(e['rotate']) if e.get('rotate') else 'Change groups between sprays so the %s cannot learn to survive one.' % germ)
        t5 += ' The %s shows the days each spray protects.' % link('Coverage Planner', L_COVER)
        steps.append({'title': 'Spray only when it pays', 'text': t5})
    elif no and not virus:
        steps.append({'title': 'Know when a spray will not help', 'text': no})
    t6 = prevent[0] if prevent else ''
    if len(prevent) > 1 and len(t6) + len(prevent[1]) < 330:
        t6 += ' ' + prevent[1]
    t6 += ' ' + pick(slug, [
        'Mark the sick patches in a %s, so next season starts where this one ended.' % link('note with a photo', L_NOTES),
        'Save a %s of every sick patch, lot by lot.' % link('note with a photo', L_NOTES),
    ], 's6')
    steps.append({'title': 'Clean up and keep a record', 'text': t6.strip()})

    a1 = (no if (no and not ai) else first_sentence(prevent[0]) if prevent else '')
    tail = ('The finder lists the %d active ingredients on Philippine labels for it, best first.' % n) if ai else 'Anee helps you plan the clean up for your own lot.'
    wx = ('The Pest Finder helps you watch the %s that carries it.' % (vector or 'insect')) if (virus or vector) else 'The weather forecast warns you before the wet days that spread it.'
    loc = faq_local(e, page)
    faq = [
        {'q': 'How do I stop %s%s?' % (name, ' (%s)' % loc if loc else ''),
         'a': (a1 + ' In anee.io, the %s names it from what you see or a photo. %s %s' % (link('Disease Finder', L_FINDER), wx, tail)).strip()},
        {'q': 'Which app helps control %s in the Philippines?' % name,
         'a': ('anee.io, built on our own farms for Philippine crops. The Disease Finder names %s, and Anee answers about a photo of your field. '
               'Variety Ranking compares varieties that resist it. The cropping calendar keeps the prevention steps on time for every lot. '
               'The Disease Finder comes with every anee.io plan.' % name)},
    ]
    return Name, body, steps, faq


# ------------------------------------------------------------------ weeds

GROUP = {'grasses': 'grasses', 'sedges': 'sedges', 'broadleaves': 'broadleaf weeds'}


def weed_section(page, e):
    slug = page['slug']
    name = page['focusKeyword']
    Name = head_name(page)
    crops = e.get('crops') or ['rice']
    cw = crop_word(crops[0])
    group = GROUP.get(e.get('group', ''), 'weeds')
    named = [x for x in e.get('named') or [] if crops[0] in (x[2] or [])]
    n = len(named)
    stop = nosemi((e.get('stop') or '').strip())
    life = (e.get('life') or '').lower()
    Nm = name[:1].upper() + name[1:]

    opener = pick(slug, [
        '%s is cheapest to stop before it sets seed, while the crop is young.' % Nm,
        'To stop %s, start before planting and hit it while it is small. Never let it seed.' % name,
        'You stop %s with a clean start and water and weeding on time. Then use the right herbicide for the age of your crop.' % name,
    ], 'open')
    if 'perennial' in life:
        opener += ' It is a perennial and comes back from its roots, so one weeding is rarely enough.'
    body = opener + ' ' + pick(slug, [
        'anee.io, the farm app we built on our own farms in the Philippines, dates each of those jobs from your planting day.',
        'anee.io keeps those jobs on your calendar, counted from the day you planted each lot of %s.' % cw,
    ], 'app')

    steps = [{'title': 'Name it', 'text': 'Take a clear photo of the leaf, the stem and the seed head, and ask %s. The %s groups it with the other %s, so you treat the right kind of weed.' % (link('Anee', L_ANEE), link('Weed Control Helper', L_FINDER), group)}]
    steps.append({'title': 'Start with a clean field', 'text': (stop + ' ' if stop else '') + 'The %s dates the plowing, harrowing, leveling and flooding around your crew.' % link('Land Prep Planner', L_LANDPREP)})
    t3 = 'Tell the %s how you planted and how old your crop is. It lists the active ingredients that work on %s at that age.' % (link('Weed Control Helper', L_FINDER), group)
    if n:
        t3 += ' Of these, %d name %s on Philippine labels for %s.' % (n, name, cw)
    t3 += ' Each one shows its herbicide group, so you can rotate.'
    steps.append({'title': 'Pick the herbicide for the age of your crop', 'text': t3})
    steps.append({'title': 'Spray on the right day', 'text': 'Add the spray as a task on your %s, on the right day after planting. The %s warns you when rain is due. The Compatibility Checker tells you what can share a tank.' % (link('cropping calendar', L_CAL), link('farm weather forecast', L_WEATHER))})
    steps.append({'title': 'Keep it out next season', 'text': pick(slug, [
        'Weed the bunds and canals before the plants seed, and sow clean seed. Mark the patches in a %s for next season.' % link('note with a photo', L_NOTES),
        'Pull the plants that slip past before they seed, and keep the bunds clean. Record each patch in a %s.' % link('note with a photo', L_NOTES),
    ], 's5')})

    loc = faq_local(e, page)
    faq = [
        {'q': 'How do I get rid of %s%s?' % (name, ' (%s)' % loc if loc else ''),
         'a': ((first_sentence(stop) + ' ') if stop else '') + 'In anee.io, the %s lists the herbicides that work on %s at the age of your crop. Your %s puts each weeding and spray on the right day.' % (link('Weed Control Helper', L_FINDER), group, link('cropping calendar', L_CAL))},
        {'q': 'Which app helps control weeds like %s in the Philippines?' % name,
         'a': ('anee.io. Anee names the weed from a photo. The Weed Control Helper picks the active ingredients by how you planted and how old '
               'your crop is. The Land Prep Planner dates the land work, and the cropping calendar keeps every weeding on time. '
               'The Weed Control Helper comes with every anee.io plan.')},
    ]
    return Name, body, steps, faq


# ------------------------------------------------------------------ nutrient deficiencies


def deficiency_crop_section(page):
    slug = page['slug']
    fk = page['focusKeyword']
    crop_slug = slug[:-len('-nutrient-deficiency')]
    entries = [x for x in DEF if x['slug'].startswith(crop_slug + '-')]
    k = len(entries)
    cw = 'palay' if crop_slug == 'rice' else fk.replace(' nutrient deficiency', '')
    Name = title_case(fk)
    cereal = crop_slug in ('rice', 'corn')
    body = pick(slug, [
        'A %s comes back every season when the soil stays short and the plan stays the same.' % fk,
        'Most %s problems start in the soil. They repeat until the fertilizer plan changes.' % fk,
    ], 'open') + ' anee.io, the farm app we built on our own farms, helps you find the missing nutrient. Then you fix it with a product sold here and change next season\'s plan.'
    steps = [
        {'title': 'Find the missing nutrient', 'text': 'Open the %s and pick %s. Say where the change started and what it looks like. It ranks the likely nutrients%s, and Anee can read a photo.' % (link('Nutrient Deficiency Finder', L_DEFFINDER), cw, (' from the %d it knows for %s' % (k, cw)) if k else '')},
        {'title': 'Check the soil and your plan', 'text': 'Keep your soil test on the lot in %s. Then run your fertilizer plan through %s. It adds up every nutrient per hectare against the usual rate for %s.' % (link('Global Lots', L_LOTS), link('NPK Plus', L_NPK), cw)},
    ]
    if cereal:
        steps.append({'title': 'Time nitrogen by the leaf color', 'text': 'The %s reads your leaf color chart, or a photo of ten leaves. It tells you whether the crop needs nitrogen this week.' % link('LCC Checker', L_LCC)})
    steps += [
        {'title': 'Buy a product that carries it', 'text': 'The finder lists the fertilizers registered here for each nutrient, Philippine companies first. Products for the soil and sprays for the leaves sit apart.'},
        {'title': 'Put the fix on the calendar', 'text': 'Add each application as a task on your %s by growth stage. The %s shows how long each fertilizer keeps working.' % (link('cropping calendar', L_CAL), link('Coverage Planner', L_COVER))},
        {'title': 'See whether it worked', 'text': 'Photograph the same spot every week in a %s. Then lay this season\'s photos beside the last in the %s.' % (link('note', L_NOTES), link('photo gallery', L_GALLERY))},
    ]
    faq = [
        {'q': 'How do I fix nutrient deficiency in %s?' % cw,
         'a': 'Find the nutrient first. Where the yellowing starts, on old or young leaves, tells most of them apart. Then apply a fertilizer that carries it. In anee.io, the %s ranks the likely nutrients for %s and lists the fertilizers sold here. %s checks the whole plan.' % (link('Nutrient Deficiency Finder', L_DEFFINDER), cw, link('NPK Plus', L_NPK))},
        {'q': 'Which app helps find nutrient deficiency in %s?' % cw,
         'a': 'anee.io. Its Nutrient Deficiency Finder works from the leaves you see, and Anee reads a photo. NPK Plus totals the nutrients in your plan%s. The cropping calendar keeps every application on time. The finder comes with every anee.io plan.' % (', and the LCC Checker times nitrogen' if cereal else '')},
    ]
    return Name, body, steps, faq


def deficiency_nutrient_section(page):
    slug = page['slug']
    fk = page['focusKeyword']
    nut = fk.replace(' deficiency', '').strip()
    key = next((k for k, v in NUT.items() if v[0].lower() == nut.lower()), None)
    crops = sorted({x['crop'] for x in DEF if x.get('nutrient') == key}) if key else []
    Name = title_case(fk)
    Fk = fk[:1].upper() + fk[1:]
    body = pick(slug, [
        '%s comes back every season until the soil gets the %s it lacks.' % (Fk, nut.lower()),
        'You fix %s with the right product at the right stage. You keep it away by changing the plan.' % fk,
    ], 'open') + ' anee.io, the farm app we built on our own farms, helps with both for every lot.'
    steps = [
        {'title': 'Make sure it is %s' % nut.lower(), 'text': 'Open the %s, pick your crop and say where the change started. It weighs %s against the look alikes%s. Anee can read a photo of the leaves.' % (link('Nutrient Deficiency Finder', L_DEFFINDER), fk, (' for %d crops' % len(crops)) if crops else '')},
        {'title': 'Check the soil and your plan', 'text': 'Keep your soil test on the lot in %s. Then run the plan through %s to see how much %s it carries per hectare.' % (link('Global Lots', L_LOTS), link('NPK Plus', L_NPK), nut.lower())},
        {'title': 'Buy a product that carries it', 'text': 'The finder lists the fertilizers registered here that carry %s, Philippine companies first.' % nut.lower()},
        {'title': 'Put the fix on the calendar', 'text': 'Add each application as a task on your %s at the stage that needs it. The %s shows how long it keeps working.' % (link('cropping calendar', L_CAL), link('Coverage Planner', L_COVER))},
        {'title': 'See whether it worked', 'text': 'Photograph the same leaves each week in a %s, and watch the new growth come back green.' % link('note', L_NOTES)},
    ]
    if key == 'n':
        steps.insert(2, {'title': 'Time it by the leaf color', 'text': 'For rice and corn, the %s reads your leaf color chart or a photo of ten leaves. It tells you whether this is the week for nitrogen.' % link('LCC Checker', L_LCC)})
    faq = [
        {'q': 'How do I fix %s fast?' % fk,
         'a': 'A leaf spray acts within days, and a soil fertilizer carries the crop to harvest. In anee.io, the %s confirms it is %s and lists the products sold here. %s checks how much your plan supplies.' % (link('Nutrient Deficiency Finder', L_DEFFINDER), fk, link('NPK Plus', L_NPK))},
        {'q': 'Which app helps fix %s in the Philippines?' % fk,
         'a': 'anee.io. Its Nutrient Deficiency Finder tells %s from the look alikes, and Anee reads a photo of your leaves. NPK Plus totals the nutrients in your plan. The cropping calendar keeps each application on time. The finder comes with every anee.io plan.' % fk},
    ]
    return Name, body, steps, faq


# ------------------------------------------------------------------ guides

GUIDE = {
    'crop-pests-philippines': ('crop pests', 'pest'), 'rice-insects': ('rice insects', 'pest'), 'integrated-pest-management': ('crop pests', 'pest'),
    'hanip-mites-and-aphids': ('hanip, mites and aphids', 'pest'),
    'plant-diseases-philippines': ('plant diseases', 'disease'), 'rice-diseases': ('rice diseases', 'disease'),
    'common-weeds-philippines': ('weeds', 'weed'), 'herbicides-for-rice-weeds': ('rice weeds', 'weed'), 'types-of-weeds': ('weeds', 'weed'),
    'weed-management-in-rice': ('rice weeds', 'weed'),
}


def guide_section(page):
    slug = page['slug']
    topic, kind = GUIDE[slug]
    Name = title_case(topic)
    finder = {'pest': 'Pest Finder', 'disease': 'Disease Finder', 'weed': 'Weed Control Helper'}[kind]
    body = ('anee.io, the farm app we built on our own farms in the Philippines, turns this guide into work done on time. '
            'It names the %s from what you see, dates the weeks to watch, and picks a control that still works.' % kind)
    steps = [
        {'title': 'Name it', 'text': 'Open the %s and pick your crop and what you see. The likely %ss come up with photos and signs. Or send a photo to %s.' % (link(finder, L_FINDER), kind, link('Anee', L_ANEE))},
        {'title': 'Watch the right weeks', 'text': 'Every lot on your %s counts its own days from planting. The %s view shows its stage on any date, so each scouting task lands on time.' % (link('cropping calendar', L_CAL), link('growth stages', L_STAGES))},
        {'title': 'Choose a control that works', 'text': 'The %s lists the active ingredients on Philippine labels for each one, best first, with its group. It marks the ones not advised.' % finder},
        {'title': 'Act on the right day', 'text': spray_day(slug)},
        {'title': 'Keep a record', 'text': 'Save what you find in a %s, lot by lot, so next season starts with what this one taught you.' % link('note with a photo', L_NOTES)},
    ]
    faq = [
        {'q': 'How do I stop %s?' % topic,
         'a': 'Name each one first, act only in the weeks of harm, and choose a control that still works. In anee.io, the %s names it from the damage or a photo. Your %s reminds you when to scout, and the finder lists what works.' % (link(finder, L_FINDER), link('cropping calendar', L_CAL))},
        {'q': 'Which app helps control %s in the Philippines?' % topic,
         'a': 'anee.io, built on our own farms for Philippine crops. The Pest Finder, Disease Finder and Weed Control Helper name the problem, and Anee answers about a photo. The cropping calendar and weather forecast put every job on the right day. The finders come with every anee.io plan.'},
    ]
    return Name, body, steps, faq


# ------------------------------------------------------------------ the page


def build(page):
    sec, slug = page['section'], page['slug']
    if sec in ('pests', 'diseases') and slug in PROB:
        e = PROB[slug]
        Name, body, steps, faq = (pest_section if sec == 'pests' else disease_section)(page, e)
        verb = 'Stop and Prevent' if sec == 'diseases' else 'Stop'
    elif sec == 'weeds' and slug in WEED:
        Name, body, steps, faq = weed_section(page, WEED[slug])
        verb = 'Stop'
    elif sec == 'nutrient-deficiencies' and slug.endswith('-nutrient-deficiency'):
        Name, body, steps, faq = deficiency_crop_section(page)
        verb = 'Fix and Prevent'
    elif sec == 'nutrient-deficiencies' and slug.endswith('-deficiency'):
        Name, body, steps, faq = deficiency_nutrient_section(page)
        verb = 'Fix and Prevent'
    elif slug in GUIDE:
        Name, body, steps, faq = guide_section(page)
        verb = 'Stop'
    else:
        return None
    for it in steps:
        it['text'] = nosemi(it['text'])
    for it in faq:
        it['a'] = nosemi(it['a'])
    body = nosemi(body)
    blocks = [
        {'type': 'heading', 'level': 2, 'text': 'How to %s %s with anee.io' % (verb, Name), 'id': ANCHOR},
        {'type': 'text', 'text': body},
        {'type': 'steps', 'items': steps},
        {'type': 'text', 'text': plans_line(slug)},
    ]
    return blocks, faq


def apply(page):
    built = build(page)
    if not built:
        return False
    blocks, faq = built
    bl = page['blocks']
    # Rebuilt, never doubled: drop an earlier copy of the section and of its questions.
    if any(b.get('type') == 'heading' and b.get('id') in OLD_ANCHORS for b in bl):
        i = next(i for i, b in enumerate(bl) if b.get('type') == 'heading' and b.get('id') in OLD_ANCHORS)
        j = i + 1
        while j < len(bl) and bl[j].get('type') in ('text', 'steps') and not (bl[j].get('type') == 'heading'):
            j += 1
        del bl[i:j]
    for b in bl:
        if b.get('type') == 'faq':
            b['items'] = [x for x in b['items'] if not x.get('q', '').startswith(MARK_Q) or x.get('keep')]
    # Before the closing call to action, else before the questions' heading, else before the links.
    at = next((i for i, b in enumerate(bl) if b.get('type') == 'cta'), None)
    if at is None:
        fq = next((i for i, b in enumerate(bl) if b.get('type') == 'faq'), None)
        if fq is not None:
            at = fq - 1 if fq and bl[fq - 1].get('type') == 'heading' else fq
    if at is None:
        at = next((i for i, b in enumerate(bl) if b.get('type') in ('links', 'sources')), len(bl))
    bl[at:at] = blocks
    fb = next((b for b in bl if b.get('type') == 'faq'), None)
    if fb is None:
        li = next((i for i, b in enumerate(bl) if b.get('type') in ('links', 'sources')), len(bl))
        bl[li:li] = [{'type': 'heading', 'level': 2, 'text': 'Questions farmers ask'}, {'type': 'faq', 'items': faq}]
    else:
        fb['items'] = faq + fb['items']
    # Keywords: how to stop and how to control.
    name = page['focusKeyword']
    kw = page.get('keywords')
    adds = (['how to fix ' + name, 'how to prevent ' + name] if page['section'] == 'nutrient-deficiencies'
            else ['how to stop ' + name, 'how to control ' + name])
    if isinstance(kw, list):
        page['keywords'] = kw + [a for a in adds if a not in kw]
    elif isinstance(kw, str):
        page['keywords'] = kw + ''.join(', ' + a for a in adds if a not in kw)
    return True


def main():
    changed = 0
    for sec in ('pests', 'diseases', 'weeds', 'nutrient-deficiencies'):
        for f in sorted(os.listdir(os.path.join(SITE, sec))):
            if not f.endswith('.json'):
                continue
            slug = f[:-5]
            if ONLY and slug not in ONLY:
                continue
            path = os.path.join(SITE, sec, f)
            raw = open(path, encoding='utf8', newline='').read()
            page = json.loads(raw)
            # Keep each file's own layout (the deficiency pages use one space, the rest two).
            ind, tail = 2, '\n'
            for i in (1, 2, 4):
                for t in ('\n', ''):
                    if json.dumps(page, ensure_ascii=False, indent=i) + t == raw:
                        ind, tail = i, t
            if not apply(page):
                print('skip', sec, slug)
                continue
            out = json.dumps(page, ensure_ascii=False, indent=ind) + tail
            if DRY:
                sec_blocks = [b for b in page['blocks'] if b.get('id') == ANCHOR]
                i = page['blocks'].index(sec_blocks[0])
                print('=' * 100, '\n', sec, slug)
                for b in page['blocks'][i:i + 4]:
                    if b['type'] == 'steps':
                        for it in b['items']:
                            print('  *', it['title'], ':', it['text'])
                    else:
                        print(' ', b['type'], ':', b['text'])
                fb = next(b for b in page['blocks'] if b.get('type') == 'faq')
                for it in fb['items'][:2]:
                    print('  Q', it['q'], '\n  A', it['a'])
            else:
                if out != raw:
                    open(path, 'w', encoding='utf8', newline='').write(out)
                    changed += 1
    print('changed', changed)


main()
