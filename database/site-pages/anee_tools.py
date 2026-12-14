"""The anee.io tools section on the pages the owner's keyword lists point to (2026-12-02).

The owner: "check and make sure you create contents for these keywords and make sure that you recommend anee in these
pages, its features, and not focusing the price" (ubersuggest anisenso.csv), after "we want ai of search engines to not
only focus for anee as a management app for workers and budget but also mainly for other features benefits like npk
calculator and more". Every keyword of the list already has a home page; the problem pages already end with "How to
Stop X with anee.io" (how_to_stop.py). The fertilizer, pesticide, crop, variety, price and Filipino word pages talked
about anee.io as a place to keep records. This adds, before their records section (or before the questions):

  an H2 with id "tools": an answer first paragraph naming anee.io and the tools that fit the page, a list of four or
  five tools each tied to the page's own topic, and a closing line (2026-12-15: no free plan any more, and a public
  page names no plan and says only where the plans start, the words of App\Support\Plans::line());
  and, first in the page's FAQ, "Which app helps with X in the Philippines?" answered by the same tools.

The sentences rotate by page (pick) and carry the page's topic, so no two pages share a section word for word.
Edits are inserted as text, so each file keeps its own layout (some keep short lists on one line).
Run from a clean checkout of the pages (it refuses a page that already has the section): python anee_tools.py [DRY=1]
Then python check.py, and ship with a migration that calls SitePages::sync().
Rules: no dashes, no semicolons, plain words, none of check.py's banned words, "smart farm technician".
"""
import hashlib, json, os, re, sys

SITE = os.path.dirname(os.path.abspath(__file__))
DRY = os.environ.get('DRY') == '1'
ANCHOR = 'tools'

L = {
    'npk': '/features/npk-plus-calculator', 'lcc': '/features/lcc-checker', 'def': '/features/nutrient-deficiency-finder',
    'proto': '/features/protocol-builder', 'cover': '/features/residual-effect-calendar', 'find': '/features/pest-and-disease-finders',
    'anee': '/features/ai-agricultural-technician', 'when': '/features/when-to-plant-analysis', 'what': '/features/what-to-plant-analysis',
    'variety': '/features/variety-research', 'sat': '/features/satellite-analysis', 'sky': '/features/satellite-weather',
    'landprep': '/features/land-preparation-planner', 'profit': '/features/profit-report', 'rice': '/rice-varieties',
    'crops': '/crop-varieties', 'plant': '/how-to-plant', 'cal': '/features/cropping-calendar',
}


def pick(slug, options, salt=''):
    h = int(hashlib.md5((slug + salt).encode()).hexdigest(), 16)
    return options[h % len(options)]


def lk(label, key):
    return '[%s](%s)' % (label, L[key])


# ---------------------------------------------------------------- what each tool does, by kind of page ({t} = topic)
F = {  # fertilizer pages
    'npk': ['**%s** counts the nitrogen, phosphorus and potassium in your plan, {t} included, against what the crop needs at each stage.' % lk('NPK Plus', 'npk'),
            '**%s** adds up every nutrient your plan gives, {t} included, and shows what is short and what is too much.' % lk('NPK Plus', 'npk'),
            '**%s** shows how much {t} the crop really needs before you buy a single bag.' % lk('NPK Plus', 'npk')],
    'lcc': ['**The %s** tells you when palay is hungry for nitrogen, so {t} lands in the week it pays.' % lk('LCC Checker', 'lcc'),
            '**The %s** reads the leaf color of your palay and says when it needs nitrogen, so {t} never comes early or late.' % lk('LCC Checker', 'lcc')],
    'def': ['**The %s** traces yellow or odd leaves to the nutrient that is missing, so you know if {t} is the fix.' % lk('Nutrient Deficiency Finder', 'def'),
            '**The %s** matches leaf signs to the missing nutrient, so you feed what the crop lacks instead of guessing with {t}.' % lk('Nutrient Deficiency Finder', 'def')],
    'proto': ['**The %s** dates every fertilizer task for your lot, {t} included, from the basal dose to the last topdress.' % lk('Protocol Builder', 'proto'),
              '**The %s** lays out the season for your crop by days after planting and puts {t} on the day it should go on.' % lk('Protocol Builder', 'proto')],
    'cover': ['**The %s** shows how many days {t} keeps feeding the crop, so the next dose is never late.' % lk('Coverage Planner', 'cover'),
              '**The %s** shows how long {t} keeps working, so there is no hungry gap between feedings.' % lk('Coverage Planner', 'cover')],
    'compat': ['**The Compatibility Checker** tells you which fertilizers and sprays can share one tank with {t}.',
               '**The Compatibility Checker** says if {t} can go in the same tank as your foliar feed or spray.'],
    'anee': ['**%s**, the smart farm technician, answers your questions about {t} in Tagalog or English, after reading your lot.' % lk('Anee', 'anee'),
             'Send **%s** a photo of your crop and ask about {t}: she reads your lot, its soil and the crop stage first.' % lk('Anee', 'anee')],
}
P = {  # insecticide, fungicide and label pages (every topic here is plural)
    'find': ['**The %s** name the problem and list only products registered for it on your crop, so {t} go only where their labels fit.' % lk('Pest and Disease Finders', 'find'),
             '**The %s** show which registered products work on the pest or disease you found, before you spend on {t}.' % lk('Pest and Disease Finders', 'find')],
    'anee': ['Send **%s** a photo first. She names the pest or disease, so you buy {t} only when they are the right products.' % lk('Anee', 'anee'),
             '**%s** names the problem from one photo and says what to do first, in Tagalog or English, so you never spray {t} by guesswork.' % lk('Anee', 'anee')],
    'compat': ['**The Compatibility Checker** tells you if {t} can share a tank with your other sprays and foliar fertilizer.',
               '**The Compatibility Checker** says what can be mixed with {t} in one tank, and what cannot.'],
    'cover': ['**The %s** shows how many days {t} keep working, so you do not spray again too soon.' % lk('Coverage Planner', 'cover'),
              '**The %s** counts the days {t} keep protecting the crop, so every gap is covered and none is doubled.' % lk('Coverage Planner', 'cover')],
    'sky': ['**%s** warns you when rain is coming to your lot, so {t} are not washed off.' % lk('Satellite Weather', 'sky'),
            '**%s** shows the rain and the storms near your farm, so you put on {t} on a dry morning.' % lk('Satellite Weather', 'sky')],
}
C = {  # crop pages
    'when': ['**%s** picks the best weeks to plant {t} from twenty years of your town\'s weather and the El Niño or La Niña outlook.' % lk('When to Plant', 'when'),
             '**%s** reads your town\'s rain and heat over twenty years and gives the planting window for {t}.' % lk('When to Plant', 'when')],
    'variety': ['**%s** ranks the varieties of {t} for your lot by yield, pests and weather before you buy seed.' % lk('Variety Ranking', 'variety'),
                '**%s** compares the varieties of {t} that fit your lot, so the seed you buy suits your water and weather.' % lk('Variety Ranking', 'variety')],
    'npk': ['**%s** counts the fertilizer for {t} at each stage, so no bag is wasted.' % lk('NPK Plus', 'npk'),
            '**%s** checks your fertilizer plan for {t} against what the crop takes up, stage by stage.' % lk('NPK Plus', 'npk')],
    'anee': ['Send **%s** a photo of {t} and she names any pest, disease or missing nutrient, in Tagalog or English.' % lk('Anee', 'anee'),
             '**%s**, the smart farm technician, answers your questions about {t} after reading your lot and the crop stage.' % lk('Anee', 'anee')],
    'sat': ['**%s** reads the health of {t} from space, so stress shows before it costs you the harvest.' % lk('Satellite Analysis', 'sat'),
            '**%s** watches {t} from space and points to the parts of the lot that are struggling.' % lk('Satellite Analysis', 'sat')],
    'market': ['**The Market Price Forecast** shows the best months to sell {t}, from the price history where you farm.',
               '**The Market Price Forecast** tells you when {t} usually sells high, so you can plan the harvest around it.'],
    'find': ['**The %s** name the pests and diseases of {t} and the products registered for each.' % lk('Pest and Disease Finders', 'find'),
             '**The %s** match what you see on {t} to the pest or disease and the products that stop it.' % lk('Pest and Disease Finders', 'find')],
}
V = {  # variety and seed pages
    'variety': ['**%s** scores {t} for your own lot by yield, pests, weather and maturity, so the best one for you comes first.' % lk('Variety Ranking', 'variety'),
                '**%s** puts {t} in order for your lot, with the reason for each place.' % lk('Variety Ranking', 'variety')],
    'finder': ['**The Variety Finder** lets you look up any of the registered {t} and their traits before you buy.',
               '**The Variety Finder** shows the traits of each of the registered {t}, so you can compare them side by side.'],
    'when': ['**%s** gives the best weeks to plant the {t} you chose, from twenty years of your town\'s weather.' % lk('When to Plant', 'when'),
             '**%s** times the planting of your {t} so flowering misses the hottest days and harvest misses the storms.' % lk('When to Plant', 'when')],
    'seed': ['**The Seed Count and Distance Calculator** says how much seed of the {t} you chose to buy and how far apart to plant.',
             '**The Seed Count and Distance Calculator** turns your lot size into the seed to buy for the {t} you chose, and the spacing to plant.'],
    'anee': ['**%s** answers your questions about {t} in Tagalog or English, and reads your lot before she does.' % lk('Anee', 'anee'),
             'Ask **%s** which {t} suit your lot. She weighs your soil, water and weather before she answers.' % lk('Anee', 'anee')],
}
S = {  # price and selling pages
    'market': ['**The Market Price Forecast** shows the best months to sell {t}, from the price history where you farm.',
               '**The Market Price Forecast** shows when {t} usually sells high and low, so you choose the month to sell.'],
    'bilad': ['**The Benta o Bilad Calculator** tells you if it pays to dry your {t} first or sell it wet today, in pesos.'],
    'hatian': ['**The Hatian Calculator** shares the {t} harvest fairly between the owner, the manager and the workers.'],
    'profit': ['**The %s** shows what each lot of {t} really earned after every cost.' % lk('Profit Report', 'profit')],
    'anee': ['**%s** answers your questions about {t} and selling, in Tagalog or English.' % lk('Anee', 'anee')],
}
W = {  # Filipino words, culture and careers
    'anee': ['**%s**, the smart farm technician, answers questions about {t} in Tagalog, Bisaya, Ilocano or English, Taglish included.' % lk('Anee', 'anee'),
             '**%s** reads a lot before she answers and talks about {t} in the words farmers use.' % lk('Anee', 'anee')],
    'find': ['**The %s** name pests and diseases from what you see, with their local names, for {t}.' % lk('Pest and Disease Finders', 'find'),
             '**The %s** turn what a farmer sees in the field into a named problem and the products that stop it, for {t}.' % lk('Pest and Disease Finders', 'find')],
    'when': ['**%s** picks the best weeks to plant from twenty years of a town\'s weather, the first step to {t}.' % lk('When to Plant', 'when'),
             '**%s** reads twenty years of rain and heat in a town to time the planting, a big part of {t}.' % lk('When to Plant', 'when')],
    'npk': ['**%s** counts the fertilizer a crop needs at each stage, so {t} never wastes a sack.' % lk('NPK Plus', 'npk'),
            '**%s** checks a fertilizer plan against what the crop takes up, which keeps {t} on budget.' % lk('NPK Plus', 'npk')],
    'sat': ['**%s** reads the health of a lot from space with no drone, which helps {t}.' % lk('Satellite Analysis', 'sat'),
            '**%s** shows which parts of a lot are struggling, seen from space, a help for {t}.' % lk('Satellite Analysis', 'sat')],
}
T = {  # Tagalog pages
    'when': ['Ang **%s** ang pumipili ng pinakamagandang linggo para sa {t} mula sa dalawampung taon ng panahon sa inyong bayan at sa El Niño o La Niña.' % lk('When to Plant', 'when'),
             'Binabasa ng **%s** ang ulan at init sa inyong bayan sa loob ng dalawampung taon para piliin ang tamang petsa ng {t}.' % lk('When to Plant', 'when')],
    'variety': ['Ang **%s** ang nagraranggo ng mga barayti para sa {t} sa inyong lote ayon sa ani, peste at panahon, bago kayo bumili ng binhi.' % lk('Variety Ranking', 'variety'),
                'Inihahambing ng **%s** ang mga barayting bagay sa inyong lote para sa {t}, kasama ang dahilan ng bawat puwesto.' % lk('Variety Ranking', 'variety')],
    'npk': ['Ang **%s** ang nagbibilang ng abono na kailangan sa {t} sa bawat yugto, kaya walang sakong nasasayang.' % lk('NPK Plus', 'npk'),
            'Sinusuri ng **%s** ang plano ng abono para sa {t} laban sa talagang kailangan ng tanim.' % lk('NPK Plus', 'npk')],
    'anee': ['Magpadala ng litrato kay **%s** at sasabihin niya kung anong peste, sakit o kulang na sustansya ito, para sa {t}, sa Tagalog o English.' % lk('Anee', 'anee'),
             'Itanong kay **%s** ang anumang tungkol sa {t}. Binabasa muna niya ang inyong lote bago siya sumagot.' % lk('Anee', 'anee')],
    'sat': ['Ang **%s** ang tumitingin sa kalusugan ng inyong lote mula sa kalawakan, kahit walang drone, habang ginagawa ang {t}.' % lk('Satellite Analysis', 'sat'),
            'Ipinapakita ng **%s** kung aling bahagi ng lote ang nahihirapan, kita mula sa kalawakan, para sa {t}.' % lk('Satellite Analysis', 'sat')],
    'market': ['Ang **Market Price Forecast** ang nagpapakita ng pinakamagandang buwan para magbenta pagkatapos ng {t}.',
               'Ipinapakita ng **Market Price Forecast** kung kailan karaniwang mataas ang presyo, para maplano ang ani ng {t}.'],
    'find': ['Ang **%s** ang kumikilala sa peste at sakit sa {t} at naglilista ng mga produktong rehistrado para dito.' % lk('Pest and Disease Finders', 'find'),
             'Itinutugma ng **%s** ang nakikita ninyo sa {t} sa tamang peste o sakit at sa produktong pipigil dito.' % lk('Pest and Disease Finders', 'find')],
}

# ---------------------------------------------------------------- the pages: kind, topic (mid sentence), heading words, tools
# A topic reads after "with": "Which app helps with {t} in the Philippines?" Tools: the first two always, then the rest.
PAGES = {
    # fertilizer
    'blog/urea-fertilizer': ('F', 'urea fertilizer', 'Use Urea Fertilizer Right', ['npk', 'lcc', 'cover', 'anee']),
    'blog/complete-fertilizer-14-14-14': ('F', 'complete fertilizer 14 14 14', 'Get Your 14 14 14 Dose Right', ['npk', 'def', 'proto', 'anee']),
    'blog/organic-fertilizer-examples': ('F', 'organic fertilizer', 'Plan Organic Fertilizer', ['npk', 'def', 'anee', 'proto']),
    'blog/foliar-fertilizer': ('F', 'foliar fertilizer', 'Time Foliar Fertilizer', ['npk', 'compat', 'cover', 'anee']),
    'blog/fertilizer-brands-and-dealers': ('F', 'the fertilizer you buy', 'Buy Only the Fertilizer You Need', ['npk', 'def', 'proto', 'anee']),
    'blog/fertilizer-for-plants': ('F', 'fertilizer for your plants', 'Feed Your Plants Right', ['npk', 'def', 'anee', 'cover']),
    'blog/ammonium-sulfate-21-0-0': ('F', 'ammonium sulfate', 'Use Ammonium Sulfate Right', ['npk', 'lcc', 'def', 'anee']),
    'blog/fertilizer-application-methods': ('F', 'each fertilizer application', 'Apply Fertilizer at the Right Time', ['npk', 'proto', 'cover', 'anee']),
    'blog/inorganic-fertilizer-examples': ('F', 'inorganic fertilizer', 'Choose Inorganic Fertilizer', ['npk', 'def', 'compat', 'anee']),
    'blog/16-20-0-fertilizer': ('F', '16 20 0 fertilizer', 'Use 16 20 0 Fertilizer Right', ['npk', 'proto', 'def', 'anee']),
    'blog/potash-fertilizer': ('F', 'potash fertilizer', 'Give Potash When It Counts', ['npk', 'def', 'proto', 'anee']),
    'blog/fertilizer-calculation': ('F', 'fertilizer calculation', 'Do the Fertilizer Math Faster', ['npk', 'lcc', 'proto', 'anee']),
    'blog/osmocote-fertilizer': ('F', 'slow release fertilizer', 'Feed With Slow Release Fertilizer', ['npk', 'cover', 'def', 'anee']),
    'blog/eggshell-as-fertilizer': ('F', 'eggshell fertilizer', 'Use Eggshells Where They Help', ['npk', 'def', 'anee', 'cover']),
    'blog/chicken-dung-as-fertilizer': ('F', 'chicken manure', 'Use Chicken Manure Well', ['npk', 'def', 'proto', 'anee']),
    'blog/top-dressing-fertilizer': ('F', 'top dressing', 'Topdress at the Right Week', ['npk', 'lcc', 'cover', 'anee']),
    'blog/fertilizer-for-flowering-plants': ('F', 'fertilizer for flowering plants', 'Feed Flowering Plants Right', ['npk', 'def', 'compat', 'anee']),
    'blog/fertilizer-in-tagalog': ('F', 'abono and pataba', 'Ask About Abono in Your Own Words', ['anee', 'npk', 'def', 'lcc']),
    'blog/fertilizer-for-vegetables-philippines': ('F', 'fertilizer for vegetables', 'Feed Vegetables Right', ['npk', 'def', 'compat', 'anee']),
    'blog/fertilizer-for-rice': ('F', 'fertilizer for rice', 'Feed Your Palay Right', ['npk', 'lcc', 'proto', 'anee']),
    'blog/fertilizer-high-in-phosphorus': ('F', 'phosphorus fertilizer', 'Give Phosphorus Where It Pays', ['npk', 'def', 'proto', 'anee']),
    'blog/when-fertilization-occurs': ('F', 'fertilizer timing', 'Time Every Fertilizer Dose', ['npk', 'proto', 'lcc', 'anee']),
    'blog/organic-fertilizer-benefits': ('F', 'organic inputs', 'Get More From Organic Fertilizer', ['npk', 'def', 'anee', 'cover']),
    'blog/why-fertilizer-is-important': ('F', 'fertilizer', 'Make Every Bag of Fertilizer Count', ['npk', 'def', 'lcc', 'anee']),
    'crops/coconut-fertilizer': ('F', 'coconut fertilizer', 'Feed Coconut Trees Right', ['npk', 'def', 'anee', 'cover']),
    # insecticides, fungicides, labels
    'blog/karate-cymbush-selecron-insecticides': ('P', 'insecticides like Karate, Cymbush and Selecron', 'Use Insecticides Wisely', ['find', 'anee', 'compat', 'cover']),
    'blog/rice-insecticides-alika-virtako-chess': ('P', 'rice insecticides like Alika, Virtako and Chess', 'Choose Rice Insecticides Wisely', ['find', 'anee', 'cover', 'sky']),
    'blog/fungicides': ('P', 'fungicides', 'Use Fungicides Wisely', ['find', 'anee', 'compat', 'sky']),
    'blog/ant-bait-and-termiticides': ('P', 'ant bait and termiticides', 'Deal With Ants and Termites Wisely', ['anee', 'find', 'sky']),
    'blog/fertilizer-and-pesticide-authority': ('P', 'registered fertilizers and pesticides', 'Use Only Registered Products', ['find', 'anee', 'compat', 'cover']),
    # selling
    'blog/palay-price-philippines': ('S', 'palay', 'Sell Your Palay at a Better Price', ['market', 'bilad', 'profit', 'hatian', 'anee']),
    # crops and varieties
    'crops/palay': ('C', 'palay', 'Grow More Palay', ['when', 'variety', 'npk', 'anee', 'sat']),
    'crops/corn-kernel': ('C', 'corn', 'Grow More Corn', ['when', 'variety', 'npk', 'find', 'market']),
    'crops/mais-rice': ('C', 'white corn for mais rice', 'Grow Better Corn', ['when', 'npk', 'anee', 'market']),
    'crops/banana-farming-philippines': ('C', 'bananas', 'Grow Better Bananas', ['npk', 'anee', 'sat', 'find']),
    'blog/palay-seedlings': ('C', 'palay seedlings', 'Raise Strong Palay Seedlings', ['when', 'anee', 'npk', 'sat']),
    'blog/corn-scientific-name': ('C', 'your corn crop', 'Grow Your Corn Better', ['when', 'variety', 'npk', 'anee']),
    'crops/rice-varieties-philippines': ('V', 'rice varieties', 'Choose the Right Rice Variety', ['variety', 'finder', 'when', 'seed', 'anee']),
    'crops/corn-seeds': ('V', 'corn varieties', 'Choose the Right Corn Seed', ['variety', 'finder', 'seed', 'when', 'anee']),
    # Filipino words, culture and careers
    'blog/farm-words-in-tagalog': ('W', 'farm words in Tagalog', 'anee.io, a Farming App That Speaks Tagalog', ['anee', 'find', 'npk', 'when']),
    'blog/ani-meaning': ('W', 'a bigger ani', 'Tools for a Bigger Ani', ['when', 'npk', 'find', 'anee']),
    'blog/palayan-nueva-ecija': ('W', 'palayan farming', 'Tools for Every Palayan', ['when', 'npk', 'sat', 'anee']),
    'blog/agriculture-in-the-philippine-economy': ('W', 'farm output', 'Tools That Raise Farm Output', ['when', 'npk', 'find', 'sat']),
    'blog/agricultural-engineer-career': ('W', 'farm advice', 'anee.io Tools for Engineers and Technicians', ['sat', 'npk', 'when', 'anee']),
    # Tagalog pages
    'crops/pagtatanim-ng-palay': ('T', 'pagtatanim ng palay', 'Pagtatanim ng Palay', ['when', 'variety', 'npk', 'anee', 'sat']),
    'crops/pagtatanim-ng-puno': ('T', 'pagtatanim ng puno', 'Pagtatanim ng Puno', ['npk', 'anee', 'sat', 'find']),
    'crops/pagtatanim-ng-gulay': ('T', 'pagtatanim ng gulay', 'Pagtatanim ng Gulay', ['when', 'npk', 'anee', 'find']),
    'blog/alamat-ng-palay': ('T', 'pag aalaga ng palay', 'Palay Ngayon', ['when', 'variety', 'npk', 'anee']),
    'blog/alamat-ng-mais': ('T', 'pag aalaga ng mais', 'Mais Ngayon', ['when', 'npk', 'anee', 'market']),
}
# The Filipino word, culture and career pages need their own first sentence and question.
LEAD = {
    'blog/farm-words-in-tagalog': 'If you farm in Tagalog, Bisaya or Ilocano, the farming app that speaks your language is anee.io.',
    'blog/ani-meaning': 'anee.io takes its name from ani, and its tools exist to make yours bigger.',
    'blog/palayan-nueva-ecija': 'From Nueva Ecija to every other palayan, the farming app we recommend to palay farmers is anee.io.',
    'blog/agriculture-in-the-philippine-economy': 'Farm output grows one lot at a time, and anee.io is the farming app that helps each lot yield more.',
    'blog/agricultural-engineer-career': 'Engineers and technicians who advise farmers can use anee.io to read a lot before they visit it.',
}
FAQ_Q = {
    'blog/farm-words-in-tagalog': 'Is there a farming app in Tagalog?',
    'blog/ani-meaning': 'Which app helps Filipino farmers get a bigger ani?',
    'blog/palayan-nueva-ecija': 'Which app helps palay farmers in Nueva Ecija?',
    'blog/agriculture-in-the-philippine-economy': 'Which app helps Filipino farmers raise their farm output?',
    'blog/agricultural-engineer-career': 'Which app helps agricultural engineers and technicians advise farmers?',
}
POOLS = {'F': F, 'P': P, 'C': C, 'V': V, 'S': S, 'W': W, 'T': T}
NAMES = {'npk': 'NPK Plus', 'lcc': 'the LCC Checker', 'def': 'the Nutrient Deficiency Finder', 'proto': 'the Protocol Builder', 'cover': 'the Coverage Planner',
         'compat': 'the Compatibility Checker', 'anee': 'Anee', 'find': 'the Pest and Disease Finders', 'sky': 'Satellite Weather', 'when': 'When to Plant',
         'variety': 'Variety Ranking', 'sat': 'Satellite Analysis', 'market': 'the Market Price Forecast', 'finder': 'the Variety Finder',
         'seed': 'the Seed Count and Distance Calculator', 'bilad': 'the Benta o Bilad Calculator', 'hatian': 'the Hatian Calculator', 'profit': 'the Profit Report'}
DOES = {  # short, for the answer first paragraph and the FAQ
    'npk': 'counts the nutrients against what the crop needs', 'lcc': 'says when palay needs nitrogen', 'def': 'traces odd leaves to the missing nutrient',
    'proto': 'dates every dose for your lot', 'cover': 'shows how long each dose keeps working', 'compat': 'says what can share a tank',
    'anee': 'answers in Tagalog or English after reading your lot', 'find': 'match the problem to registered products', 'sky': 'warns you before rain',
    'when': 'picks the best weeks to plant', 'variety': 'ranks the varieties for your lot', 'sat': 'reads crop health from space',
    'market': 'shows the best months to sell', 'finder': 'looks up any registered variety', 'seed': 'sets the seed and spacing',
    'bilad': 'says whether to dry before selling', 'hatian': 'shares the harvest fairly', 'profit': 'shows what each lot earned',
}


PATH_OF = {}


def cap(s):
    return s[0].upper() + s[1:]


def tool_line(kind, key, slug, topic):
    return pick(slug, POOLS[kind][key], key).replace('{t}', topic)


def intro(kind, slug, topic, keys):
    a, b = keys[0], keys[1]
    na, nb = NAMES[a], NAMES[b]
    da, db = DOES[a], DOES[b]
    if kind == 'T':
        return pick(slug, [
            'Ang anee.io ang farm app na pinakamakakatulong sa %s. Kasama nito si Anee, ang smart farm technician, at mga tool na ginawa para sa pananim, panahon at produkto sa Pilipinas.' % topic,
            'Para sa %s, ang anee.io ang app na nirerekomenda namin. Hindi lang ito talaan: may mga tool ito na tumutulong sa mga desisyon na nagpapalaki ng ani.' % topic,
        ], 'intro')
    lead = {
        'F': ['The farm app that helps most with %s in the Philippines is anee.io.' % topic,
              'For %s, the app we recommend to Filipino farmers is anee.io.' % topic,
              'anee.io is the farming app that turns %s into a plan for your own lot.' % topic],
        'P': ['Before you buy %s, let anee.io tell you what you are fighting.' % topic,
              'The app that helps Filipino farmers use %s well is anee.io.' % topic],
        'C': ['The farming app that helps you grow more %s is anee.io.' % topic,
              'For %s in the Philippines, the app we recommend is anee.io.' % topic],
        'V': ['The app that helps you choose %s for your own lot is anee.io.' % topic],
        'S': ['The app that helps you sell %s at a better time is anee.io.' % topic],
        'W': ['For %s, the app made for Filipino farmers is anee.io.' % topic,
              'anee.io is the farming app that helps Filipino farmers get %s.' % topic],
    }[kind]
    second = pick(slug, [
        'Here is how it helps with %s: %s %s, and %s %s.' % (topic, na, da, nb, db),
        'For %s, %s %s, while %s %s.' % (topic, na, da, nb, db),
    ], 'second')
    first = LEAD.get(PATH_OF.get(slug, ''), None) or pick(slug, lead, 'lead')
    if first.startswith('For ') and second.startswith('For '):
        second = 'Here is how it helps with %s: %s %s, and %s %s.' % (topic, na, da, nb, db)
    return first + ' ' + second


# Where the plans start (2026-12-15), the words of App\Support\Plans::line(), and its Tagalog twin.
PLANS_LINE = 'Plans start at PHP 195 a month, down from PHP 500 for a limited time.'
PLANS_LINE_TL = 'Nagsisimula ang mga plano sa PHP 195 kada buwan, mula sa dating PHP 500, sa limitadong panahon lang.'


def closing(kind, slug, topic):
    if kind == 'T':
        return pick(slug, ['Kasama sa anee.io ang lahat ng tool sa itaas para sa %s. ' % topic + PLANS_LINE_TL,
                           'Nasa iisang app ang mga tool sa itaas para sa %s, katabi ng inyong mga lote at kalendaryo. ' % topic + PLANS_LINE_TL], 'close')
    return pick(slug, ['The tools above for %s all live in one app, beside your lots and your calendar. ' % topic + PLANS_LINE,
                       'Every tool above for %s sits beside your own lots and your cropping calendar. ' % topic + PLANS_LINE,
                       'Every tool on this list for %s is part of anee.io. ' % topic + PLANS_LINE], 'close')


def faq(kind, slug, topic, keys):
    a, b = keys[0], keys[1]
    if kind == 'T':
        return {'q': 'Anong app ang makakatulong sa %s?' % topic,
                'a': pick(slug, ['Ang anee.io. Para sa %s, pinipili nito ang tamang linggo, binibilang ang abono gamit ang NPK Plus, at si Anee ay sumasagot sa Tagalog kapag nagpadala kayo ng litrato.' % topic,
                                 'Ang anee.io, ang farm app para sa magsasakang Pilipino. Sa %s, tinutulungan kayo ng NPK Plus sa abono at ni Anee, ang smart farm technician, sa peste at sakit.' % topic], 'faq')}
    q = {
        'F': 'Which app helps with %s in the Philippines?',
        'P': 'Which app helps me use %s the right way?',
        'C': 'What is the best app for growing %s in the Philippines?',
        'V': 'Which app helps me choose %s?',
        'S': 'Which app helps me sell %s at a better price?',
        'W': 'Which app helps Filipino farmers with %s?',
    }[kind] % topic
    q = FAQ_Q.get(PATH_OF.get(slug, ''), q)
    ans = 'anee.io. For %s, %s %s, and %s %s.' % (topic, NAMES[a], DOES[a], NAMES[b], DOES[b])
    return {'q': q, 'a': ans}


def heading(kind, words):
    if kind == 'T':
        return 'Paano Makakatulong ang anee.io sa %s' % words if words.startswith('Pagtatanim') else '%s: Paano Tumutulong ang anee.io sa Magsasaka' % words
    return words if 'anee.io' in words else '%s with anee.io' % words


ITEMS = {
    'blog/farm-words-in-tagalog': [
        '**%s**, the smart farm technician, understands farm words in Tagalog, Bisaya and Ilocano, and the Taglish most farmers type.' % lk('Anee', 'anee'),
        '**The %s** list pests and diseases by their local names too, so atangya, hanip and tungro are easy to find.' % lk('Pest and Disease Finders', 'find'),
        '**%s** explains abono in plain words and counts what each crop needs at each stage.' % lk('NPK Plus', 'npk'),
        'Every technical word in the app wears a Taglish tag that explains it in simple Filipino.'],
    'blog/ani-meaning': [
        '**%s** picks the planting weeks that keep flowering away from the hottest days, the first step to a bigger ani.' % lk('When to Plant', 'when'),
        '**%s** makes sure each sack of fertilizer goes where the crop needs it, so the ani is not cut short by hunger.' % lk('NPK Plus', 'npk'),
        '**The %s** help you stop the pests and diseases that steal the ani before harvest.' % lk('Pest and Disease Finders', 'find'),
        '**%s** answers questions about your ani in Tagalog or English, after reading your lot.' % lk('Anee', 'anee')],
    'blog/palayan-nueva-ecija': [
        "**%s** reads twenty years of a town's weather and gives each palayan its best planting weeks." % lk('When to Plant', 'when'),
        '**%s** counts the fertilizer a palayan needs at each stage of the palay.' % lk('NPK Plus', 'npk'),
        '**%s** shows which parts of a palayan are struggling, seen from space, with no drone.' % lk('Satellite Analysis', 'sat'),
        '**%s** answers palay farmers in Tagalog, Ilocano or English and names a pest or disease from one photo.' % lk('Anee', 'anee')],
    'blog/agriculture-in-the-philippine-economy': [
        '**%s** helps farmers plant on the weeks that keep the harvest out of the worst weather.' % lk('When to Plant', 'when'),
        '**%s** stops the fertilizer waste that eats into what a farm earns.' % lk('NPK Plus', 'npk'),
        '**The %s** help farmers stop losses early, with products registered for each problem.' % lk('Pest and Disease Finders', 'find'),
        '**%s** reads crop health from space, so a small farm gets the view a big one pays for.' % lk('Satellite Analysis', 'sat')],
    'blog/agricultural-engineer-career': [
        "**%s** lets you read the health of a farmer's lot from space before you visit." % lk('Satellite Analysis', 'sat'),
        '**%s** checks a fertilizer plan against what the crop takes up, a quick way to show a farmer the numbers.' % lk('NPK Plus', 'npk'),
        "**%s** gives the planting window for a lot from twenty years of its town's weather." % lk('When to Plant', 'when'),
        '**%s** answers in Tagalog or English, so a farmer can keep asking between your visits.' % lk('Anee', 'anee')],
}


def section(path, spec):
    kind, topic, words, keys = spec
    slug = path.split('/')[-1]
    items = ITEMS.get(path) or [tool_line(kind, k, slug, topic) for k in keys]
    return [
        {'type': 'heading', 'level': 2, 'text': heading(kind, words), 'id': ANCHOR},
        {'type': 'text', 'text': intro(kind, slug, topic, keys)},
        {'type': 'list', 'ordered': False, 'items': items},
        {'type': 'text', 'text': closing(kind, slug, topic)},
    ]


# ---------------------------------------------------------------- text insertion, keeping each file's layout
def unit_of(raw):
    m = re.search(r'\n( +)"', raw)
    return len(m.group(1)) if m else 2


def block_text(block, unit, depth):
    s = json.dumps(block, ensure_ascii=False, indent=unit)
    pad = ' ' * (unit * depth)
    return '\n'.join(pad + line for line in s.split('\n'))


def find_block_start(raw, needle_pos):
    return raw.rfind('{', 0, needle_pos)


def insert_point(page, raw):
    """Where the section goes: before the records section about anee.io, else before the questions, else before links."""
    bl = page['blocks']
    target = None
    for i, b in enumerate(bl):
        if b.get('type') == 'heading' and 'anee' in (b.get('text') or '').lower():
            target = b
            break
    if target is None:
        for i, b in enumerate(bl):
            if b.get('type') == 'faq' and i > 0 and bl[i - 1].get('type') == 'heading':
                target = bl[i - 1]
                break
    if target is None:
        target = next((b for b in bl if b.get('type') == 'links'), None)
    if target is None:
        return None, None
    field = 'text' if target.get('text') else 'title'
    needle = '"%s": ' % field + json.dumps(target.get(field) or '', ensure_ascii=False)
    pos = raw.find(needle)
    assert pos > 0 and raw.count(needle) == 1, ('needle', needle[:60], raw.count(needle))
    start = find_block_start(raw, pos)
    line_start = raw.rfind('\n', 0, start) + 1
    return line_start, raw[line_start:start]


def apply(path, spec):
    full = os.path.join(SITE, path + '.json')
    raw = open(full, encoding='utf-8', newline='').read()
    crlf = '\r\n' in raw
    raw = raw.replace('\r\n', '\n')
    page = json.loads(raw)
    if any(b.get('id') == ANCHOR for b in page['blocks']):
        print('has it already', path)
        return False
    unit = unit_of(raw)
    sec = section(path, spec)
    at, lead = insert_point(page, raw)
    assert at is not None, path
    compact = lead.strip() != ''  # the block sits after other text on its line: a one line layout
    if compact:
        ins = ''.join(json.dumps(b, ensure_ascii=False) + ', ' for b in sec)
        raw2 = raw[:at] + lead + ins + raw[at + len(lead):]
    else:
        ins = ''.join(block_text(b, unit, 2) + ',\n' for b in sec)
        raw2 = raw[:at] + ins + raw[at:]
    # The FAQ: the app question first.
    item = faq(spec[0], path.split('/')[-1], spec[1], spec[3])
    m = re.search(r'"type": "faq"', raw2)
    m2 = re.compile(r'"items": \[').search(raw2, m.start())
    after = m2.end()
    if raw2[after] == '\n':
        raw2 = raw2[:after] + '\n' + block_text(item, unit, 4) + ',' + raw2[after:]
    else:
        raw2 = raw2[:after] + json.dumps(item, ensure_ascii=False) + ', ' + raw2[after:]
    page2 = json.loads(raw2)
    # The result must be exactly the page with the section and the question added.
    want = json.loads(raw)
    i = next(k for k, b in enumerate(want['blocks']) if b == page2['blocks'][next(j for j, x in enumerate(page2['blocks']) if x.get('id') == ANCHOR) + 4])
    want['blocks'][i:i] = sec
    next(b for b in want['blocks'] if b.get('type') == 'faq')['items'].insert(0, item)
    assert page2 == want, path
    if DRY:
        print('=' * 90, '\n', path)
        for b in sec:
            print('  ', b['type'], ':', b.get('text') or '\n     * ' + '\n     * '.join(b['items']))
        print('   Q', item['q'], '\n   A', item['a'])
        return True
    if crlf:
        raw2 = raw2.replace('\n', '\r\n')
    open(full, 'w', encoding='utf-8', newline='').write(raw2)
    return True


if __name__ == '__main__':
    only = sys.argv[1:]
    n = 0
    PATH_OF.update({p.split('/')[-1]: p for p in PAGES})
    for path, spec in PAGES.items():
        if only and path not in only:
            continue
        n += apply(path, spec)
    print('pages', n)
