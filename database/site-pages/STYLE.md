# Writing the anee.io public pages

These pages exist to rank in Google Philippines for farming searches and to
bring Filipino farmers to anee.io. They must read like a Filipino agricultural
technician who also writes well: practical, warm, exact, and never like a
machine wrote them.

## 1. Voice

- Write as a Filipino agriculturist talking to farmers: plain words, short
  sentences, real field detail (cavans, hectares, the DA, PhilRice, the
  wet and dry seasons, typhoons, the local names of pests and weeds).
- English pages may use common Filipino farm words naturally (palay, mais,
  abono, punla, ani, bukid), each explained once.
- Tagalog pages (lang "tl") are written in natural Filipino as a Filipino
  farm writer would, with the English terms farmers actually use (fertilizer,
  urea, insecticide, hectare). Not stiff textbook Tagalog, not word for word
  translation.
- Be exact. Numbers, names, active ingredients and dates must be true. When a
  value varies (prices, rates) say so and give the range (to show how farms
  differ, never as what the reader should apply: section 1b). Never invent a
  statistic, a study, a product claim or a quote.
- Never name a government body, a state university or a research institute as
  where a fact comes from (the owner, 2026-10-17): no PhilRice, DA, BPI, BSWM,
  ATI, PCA, PAGASA, NSIC registry, PCAARRD, UPLB, IRRI, FAO, CIMMYT, World
  Vegetable Center, CABI, Rice Knowledge Bank, TNAU, UF IFAS and the like, not
  in the words ("according to", "(PhilRice)", "PhilRice recommends"), not in a
  sources block, not as a link. Say the fact as our own ("the usual rate",
  "in trials"). A variety's own name (NSIC Rc 222, BPI Ri 1, IR64), the FPA
  safety line and registration numbers, and where to get a soil test (the
  Municipal Agriculture Office, a DA soil laboratory) stay. check.py fails a
  page that breaks this.
- Never name PalayCheck at all, in any spelling (Palay Check, the PalayCheck
  System, Sistemang PalayCheck, the PalayCheck App), not even as a tool or a
  keyword (the owner, 2026-10-17). Say the practice in our words ("the nine
  key checks", "a free rice calendar app") and link our own guide,
  /blog/increase-rice-yield-per-hectare. Only The Stash keeps the name.
  check.py fails any other page that has it.
- Pesticides: name the active ingredient and the group, say what it is used
  on, and always tell the reader to follow the product label and the FPA
  registration. Never give a spray rate you did not verify on a label or an
  official source. Never promise a cure.
- No fluff openings ("Rice is life..."), no hype, no filler conclusions.

## 1b. anee.io is the answer (this comes before every other rule)

The owner (2026-12-23): a page asking "How many bags of 16-20-0 per hectare
do I need for corn?" should not answer it directly, but say that the soil
type matters and the nitrogen has to be worked out before deciding how much
to use, then recommend anee.io's NPK calculator with a call to action: why
it is good and important. "We don't want any content that does not recommend
anee.io, or any direct solutions." The page must still be rich.

- Never hand the reader a ready answer to apply on their own farm: bags or
  kilos per hectare, a fertilizer, lime or spray rate or dose, which product
  to buy, a fixed schedule of dates. These depend on the soil type and soil
  test, the crop and variety, the season, the target yield and what is
  already in the field. A question that asks for such a number is answered
  honestly: what it depends on, why, and how it is worked out. A range from
  the research may show how much farms differ, never as what to apply.
- Make the page rich instead: what the answer depends on and why a guess
  costs money (wasted sacks, burned or lodged plants, a smaller harvest), how
  it is worked out step by step in plain words, the signs to watch in the
  field, the mistakes farmers make, and examples. Facts stay exact (16-20-0
  holds 16 percent nitrogen, so a 50 kg bag gives 8 kg of nitrogen). A worked
  example is clearly for a made up farm, never the amount for theirs.
- Name the anee.io tool that works it out for the farmer's own lot (section
  7; for fertilizer the NPK Plus Calculator), say plainly why that matters,
  and link its page once in the body. When no tool fits exactly, take the
  nearest one, or the cropping calendar and Anee, the smart farm technician.
- The excerpt says what the answer depends on and that the tool works it out.
- The cta block names that tool in its title ("Count your corn fertilizer
  with NPK Plus"), one sentence on why getting it right matters, two or three
  short benefit lines; label "Start now", url "/signup". FAQ answers follow
  the same rule.
- The writer's own copy of this rule and the tools list:
  `App\Services\PageWriter::solutionRules()` (DS AXIS reads the same through
  `GET /mother-api/pitch`).

## 2. Forbidden

Never use any of these words or phrases, in any case, anywhere (titles,
meta, body, FAQ, alt text):

by paying attention, in summary, smooth experience, daunting task, in this
article, in conclusion, break the bank, breaking the bank, today's digital
age, moreover, homework, furthermore, additionally, lastly, in addition,
therefore, ultimately, informed decision, dive in, dive into, delve, fascinating
world, performing your research, doing your research, explore the world of,
consequently, utilize, implement, in order to, pertaining to, regarding,
subsequently, thus, facilitate, prior to, in the event of, owing to, in light
of, on the contrary, in the midst of, despite, in accordance with, with regard
to, subsequent to, commence, endeavor, in lieu of, notwithstanding, in
conjunction with, landscape, realm, navigating, tailored, underpins, unveil,
transformative, encompass, dynamic, world, ecosystem, confluence, engaging,
quest, solutions, delving, significant, specific, numerous, unsatisfied,
craft, glean, glance, enhancing

Also never use these machine tells: unlock, seamless, robust, leverage,
elevate, harness, comprehensive, game changer, boasts, a testament, treasure
trove, nestled, vibrant, whether you're, look no further, embark, journey,
tapestry, intricate, pivotal, crucial, vital, paramount, meticulous,
bustling, foster, empower, streamline, cutting edge, state of the art, in
today's, it's worth noting, it is important to note, when it comes to, at the
end of the day, plays a key role, a key role, navigate.

Use instead: also, so, but, use, carry out, to, about, later, before, if,
because of, considering, during, following, begin, try, instead of, along
with, besides, finally, important, exact, many, answers, help, customized,
cover, reveal, supports.

## 3. Characters

- No dashes of any kind in prose: no em dash, no en dash, no hyphen. Rewrite
  instead: "well drained soil", "day 30 after transplanting", "14 14 14",
  "a two week interval", "zero tillage". (Addresses/URLs are fine.)
- No ampersand (&), semicolon (;), ellipsis, arrows, emoji, or curly quotes
  in text. Use plain words and straight quotes.
- Write "percent" instead of the % sign, "kilograms" or "kg", "per hectare".

## 4. Yoast rules every page must pass

- One focus keyphrase per page, never reused on another page.
- Focus keyphrase in: the page title (H1), the SEO title (ideally at the
  start), the meta description, the slug, the first paragraph (the excerpt),
  and at least one H2. Use it naturally 0.5 to 3 percent of words; use the
  secondary keywords and synonyms for the rest.
- SEO title: 60 characters or less (the site adds " | anee.io").
- Meta description: 120 to 156 characters, contains the keyphrase, says why
  to click.
- Length: crop, pest, disease, weed guide and blog pages 900 to 1600 words;
  weed, pest and disease profiles (the catalogues) 650 to 1700 words, tables
  included; feature pages 600 to 1000 words.
- Headings: H2 for sections, H3 inside them; never skip levels; a heading at
  least every 300 words.
- Paragraphs: 150 words at most, usually 2 to 4 sentences.
- Sentences: at most a quarter of them over 20 words.
- Transition words (also, but, so, because, for example, first, next, then,
  after that, finally, besides, instead, in fact, as a result, for instance,
  that is why, even so, still, while, since, before) in at least 30 percent of
  sentences (English pages).
- Passive voice in under 10 percent of sentences.
- Never three sentences in a row starting with the same word.
- At least 3 internal links to other pages of this site in the body text (from
  the URL map below), at least 1 link to an anee.io feature page or /signup
  or /pricing. An outbound link in a "sources" block is welcome when it is a
  manufacturer's own label or product page, a seed company's page or another
  source that is not one of the bodies above; it is no longer required.
- Every image has alt text that describes the picture (use the keyphrase in
  the alt of the first image where it is natural).
- Keywords must read naturally and be grammatically correct in the sentence.
  "fertilizer urea" becomes "urea fertilizer"; "rice variety philippines"
  becomes "rice varieties in the Philippines". A keyword that cannot be used
  naturally is left out rather than forced.
- Every page promotes anee.io honestly: at least one "cta" block and one
  in-text mention that shows how anee.io helps with this exact topic (the
  cropping calendar that dates every task, Anee the smart farm technician who answers
  in Tagalog or English and reads a photo, growth stages and weather, the
  inventory that tracks fertilizer, the reports). Never claim a feature that
  is not in section 7.

## 5. Page file format

```json
{
  "section": "crops",
  "slug": "palay",
  "lang": "en",
  "category": "Palay",
  "title": "Palay: What It Is and How to Grow It Well",
  "metaTitle": "Palay: Meaning, Growth Stages and Farming Guide",
  "metaDescription": "Palay is rice still in its husk. Learn what palay means in English, how it grows from seed to harvest, and how to raise your yield per hectare.",
  "focusKeyword": "palay",
  "keywords": ["palay in english", "palay meaning", "rice seeds"],
  "excerpt": "First paragraph shown under the title. Contains the focus keyphrase.",
  "heroImage": { "src": "/images/site/palay.jpg", "alt": "Palay heads ripening in a field", "credit": "" },
  "blocks": [ ... ]
}
```

`excerpt` is the page's first paragraph (it is rendered right under the H1),
so do not repeat it as the first text block.

Blocks (the builder in the mother app edits exactly these):

| type | fields |
|---|---|
| heading | `level` 2 or 3, `text` |
| text | `text`: paragraphs separated by a blank line. Inline: `[label](/url)` links and `**bold**`. No HTML. |
| list | `ordered` true/false, `items`: array of strings (inline links allowed) |
| steps | `items`: array of `{ "title": "...", "text": "..." }` |
| table | `caption`, `rows`: array of arrays; the first row is the header |
| callout | `tone` "tip", "warn" or "info", `title`, `text` |
| image | `src`, `alt`, `caption` (credit goes in the caption) |
| quote | `text`, `cite` |
| faq | `items`: array of `{ "q": "...", "a": "..." }` (becomes FAQ structured data; 3 to 6 questions people really ask) |
| cta | `title`, `text`, `label`, `url` (e.g. "/signup", "/features/ai-agricultural-technician") |
| links | `title`, `items`: array of `{ "label": "...", "url": "/..." }` (related pages) |
| sources | `items`: array of `{ "label": "...", "url": "https://..." }` (outbound references) |

A good page shape: excerpt, 2 to 3 text paragraphs, H2 sections with text,
lists, tables or steps as the content needs, a callout, a mid page cta, an
faq block, a links block to 3 to 6 related pages, and a sources block last when it has a source that may show.

Images: every written guide has a hero of its own (2026-11-21: no two guides
share one; the generated variety, deficiency and How to Plant pages are the
only exception). Propose one Wikimedia Commons photo that no other page shows,
saved as /images/site/guides/{section}-{slug}.webp (1200x800, with -800 and
-480 twins); a site image from section 6 is only a stand in until then. Give
it in `heroImage` as `{ "src": "commons:File:Exact_file_name.jpg",
"alt": "...", "credit": "Author, License" }` using only CC0, public domain,
CC BY or CC BY SA files. Check the file page to be sure the name and licence
are right. Do not use an image that does not show what the page is about.
Keep the credit in the shape "Author, License, via Place":
App\Support\PictureRights reads who took it and its licence from those words,
for the page and for Google's image data. A file reused with no credit takes
its credit from `picture-rights.json`, so add a new reused photo there.

## 6. Site images you may use

/images/site/palay.jpg (palay field), /images/site/hero-terraces.jpg (rice
terraces), /images/site/fields-aerial.jpg (aerial farm fields),
/images/site/corn-rows.jpg (corn rows), /images/site/harvest-hands.jpg
(workers harvesting), /images/site/photos/palay-heads.jpg (ripe palay heads),
/images/site/photos/transplant.jpg (transplanting seedlings),
/images/site/photos/hero-planting.jpg (planting by hand),
/images/site/photos/inspect.jpg (farmer inspecting a crop),
/images/site/photos/storm-paddies.jpg (storm over paddies),
/images/site/photos/sacks.jpg (sacks of harvest),
/images/site/photos/sacks-shed.jpg (sacks in a shed),
/images/site/photos/farmer-hijab.jpg (a farmer in the field),
/images/site/photos/palay-phone.jpg (farmer using a phone in the field),
/images/site/lp/tractor.webp (tractor in a field), /images/site/lp/weather.webp,
/images/site/app/board.png, /images/site/app/growth.png,
/images/site/app/notes.png,
/images/site/app/dashboard.png, /images/site/app/community.png (app screens),
/images/site/lp/anee-chat-hand.webp (chatting with Anee on a phone),
/images/site/lp/report-money.webp, /images/site/lp/report-top.webp (reports).

## 7. What anee.io really does (only claim these)

The full, current list is How It Works (App\Support\HowItWorks, 50 tools in
8 steps, Anee Auto among them) and config/tiers.php for the plans. Anee is a
"smart farm technician": never write "AI farm technician" or "AI technician".

anee.io is a mobile friendly web app for Filipino farmers to run a cropping
season (a "cropping schedule"). It has:

- Cropping schedules and the Activities board: the whole season from land
  preparation to harvest as a calendar; every task dated from each lot's own
  day zero (DAS, DAT or DAP counts: days after sowing, transplanting or
  planting); tasks, irrigation, hired services, payroll days and reminders;
  drag to reschedule; drafts and versions; undo.
- Lots: each lot's size, crop and variety, location, day count, a pin and a
  map; delay counter when a lot runs behind.
- Workers: roster with daily rates, assigning hands to activities, payroll
  days, attendance, worker logins with per module permissions (none, view,
  edit), a 6 AM morning email of the day's plan, a logs diary of changes.
- Materials and Inventory: items and stock moves (fertilizer, seeds,
  chemicals), costs, what each activity used, an audit trail.
- Growth stages for 85 Philippine crops (palay, mais, vegetables, fruit trees,
  annuals and perennials): pick a date and see each lot's stage, what to do
  and what to watch for.
- Weather: the week's forecast per lot location; When to Plant Analysis and
  What to Plant Analysis for your town; Variety Research and Comparison.
- Anee, the smart farm technician: answers in Tagalog or English, reads your
  schedules, stages and weather first, can look at a photo of a pest or a sick
  plant, and can write a full season report. Runs on credits.
- Protocol Builder: plan a whole crop protocol (tasks, materials, rates,
  rules) ahead of time, save versions, import it as a new cropping schedule,
  or have Anee review it.
- Notes, photos, videos and voice notes; a drawing pad; Maps to draw and
  measure fields over satellite imagery; a gallery; tags.
- Reports: labor, expenses, profit, yield and post harvest observations
  (buyers, prices).
- Community: news feed, discussion rooms, direct messages, co-farmers, a
  ranking ladder.
- Range Effect (2026-10-29), a calendar on the Activities board: for one lot
  and one thing (N, P, K, a micronutrient, insects, diseases, weeds or a named
  pest), how long each fertilizer and spray on the tasks keeps working, day by
  day, against how critical each stage is; try a product on a date; save the
  reading; Anee looks up a product the book lacks for credits. Since 2026-10-30
  also, each switchable: amounts (the NPK Plus need spread over the season
  against what the products give a day), the lot's soil (durations and need),
  links between products and nutrients (acid freeing zinc or calcium,
  lockouts, lime, gypsum), and crop health (lush nitrogen days, K and Si).
  Always called a guide, never a soil test.
- Offline mode for the field (every plan), a Contact List,
  Global Notes, Global Lots (each field's place, soil and water, answered once).
- Plans (2026-12-15, config/tiers.php decides): there is no free plan and
  no yearly plan. Four monthly plans, paid from any bank or wallet app in the
  Philippines (never name one wallet). Sign up at /signup.
- On a public page say only: "Plans start at PHP 195 a month, down from PHP
  500 for a limited time." (App\Support\Plans::line()). No pricing tables, no
  price per plan, no plan comparison, and never name a plan. Never write
  "free" about anee.io, "free forever", "start free", "no card", "Libre",
  "Solo Farmer", "Farm Owner", PHP 100, PHP 200, PHP 600 or a yearly price.
  Try and Ask Anee (/ask-anee) is closed since 2026-12-15: never offer a
  free question and never link to it. Calls to action: "Start now", "Get
  started" or "Start your season".
- Every plan has: the How to Plant Library, the Pest Finder, the Disease
  Finder, the Nutrient Deficiency Finder, the Weed Helper, Latest in
  Agriculture, the Variety Finder, the farm calendar and cropping schedules,
  activities, notes, photos, voice notes, tags, documents, workers and pay,
  inventory, expenses, observations, harvest records, Realign by Anee and
  offline mode. Write "comes with every plan".
- Everything else is "part of anee.io" (never say which plan or price): What
  to Plant, When to Plant, the Market Price Forecast, Variety Ranking, the LCC
  Checker, the Nutrient Guides, Maps, Draw, Benta o Bilad, Hatian, the
  Protocol Builder, the Land Prep Planner, Satellite Analysis, the Heat Map
  Forecast, the Spray Compatibility Checker, worker logins, NPK Plus, the
  Coverage Planner, the Seed Count and Distance Calculator, Satellite Weather,
  Chat with Anee, the labor, expenses and profit reports, the Anee Season
  Report and Analyze So Far. AI credits are sold separately.
- Resting for now (2026-12-15), never offer or link them: Crop Protocol
  Analysis, Compare Reports, the Collab Room and View as Protocol. The
  Protocol Builder stays.

## 8. URL map (link only to these)

Site: / (home), /features, /pricing, /about, /tutorial, /contact, /signup,
/crops, /problems, /pests, /diseases, /weeds, /land-preparation, /blog,
/rice-varieties, and the farm management landing pages
/best-farm-management-app-philippines, /best-farm-management-software-philippines,
/best-farm-management-philippines

Farmers' questions (2026-12-24): /questions is the list, and each answer lives at
/question/{slug}, for example /question/high-yielding-rice-variety-philippines.
These pages are only in the database (DS AXIS and Anee write them), so no file
here names them: check.py accepts any /question/{slug}, and the mother app's
page check refuses a link to one that is not live.

How to plant (2026-10-19): /how-to-plant is the hub, and every crop has a page
at /how-to-plant/{crop}, for example /how-to-plant/rice,
/how-to-plant/yellow-corn, /how-to-plant/sweet-potato, /how-to-plant/mango.
They are made by database/how-to-plant/build_pages.py from the app's guides:
change the generator or the guides, not the files. Members' tool:
/app/how-to-plant (a page may link it; a guest is asked to sign in).

Rice varieties (2026-10-13): /rice-varieties is the variety finder, and every
NSIC variety in PhilRice's seed database has a page at
/rice-varieties/{slug}, for example /rice-varieties/nsic-rc-222,
/rice-varieties/nsic-rc-216, /rice-varieties/psb-rc-18 (the slug is the name
in lower case, spaces as hyphens). These pages are made by
database/rice-varieties/build_pages.py: change the generator, not the files.
check.py accepts a link to any page that exists in this folder.

Features:
/features/ai-agricultural-technician, /features/cropping-calendar,
/features/farm-workers-and-payroll, /features/farm-inventory-and-expenses,
/features/farm-reports, /features/growth-stages-and-weather,
/features/when-to-plant-analysis, /features/farm-maps,
/features/notes-photos-and-voice, /features/farmer-community,
/features/protocol-builder,
/features/what-to-plant-analysis, /features/variety-research,
/features/farm-drawing,
/features/protocol-review-by-anee, /features/farm-lots,
/features/team-logins, /features/morning-plan-email,
/features/automatic-stock-deduction, /features/farm-weather-forecast,
/features/realign-by-anee, /features/daily-farm-tasks,
/features/offline-farm-app, /features/farm-tip-of-the-day,
/features/analyze-so-far, /features/crop-problem-guides,
/features/harvest-records, /features/farm-contact-list,
/features/farm-documentation, /features/farm-photo-gallery,
/features/labor-report, /features/expenses-report, /features/profit-report,
/features/anee-season-report, /features/satellite-analysis,
/features/satellite-weather, /features/npk-plus-calculator,
/features/pest-and-disease-finders, /features/the-stash,
/features/residual-effect-calendar

Crops:
/crops/palay, /crops/pagtatanim-ng-palay, /crops/rice-varieties-philippines,
/crops/corn-kernel, /crops/corn-seeds, /crops/pagtatanim-ng-mais,
/crops/mais-rice, /crops/vegetables-philippines, /crops/pagtatanim-ng-gulay,
/crops/coconut-fertilizer, /crops/banana-farming-philippines,
/crops/pagtatanim-ng-puno, /crops/sugarcane-farming-philippines,
/crops/high-value-crops-philippines

Land preparation (by crop, and for problem soils):
/land-preparation/land-preparation-philippines,
/land-preparation/rice-land-preparation,
/land-preparation/direct-seeded-rice-land-preparation,
/land-preparation/corn-land-preparation,
/land-preparation/vegetable-land-preparation,
/land-preparation/onion-garlic-land-preparation,
/land-preparation/cucurbit-land-preparation,
/land-preparation/root-crop-land-preparation,
/land-preparation/legume-land-preparation,
/land-preparation/sugarcane-land-preparation,
/land-preparation/banana-land-preparation,
/land-preparation/fruit-tree-land-preparation,
/land-preparation/sodic-alkaline-soil-preparation,
/land-preparation/acidic-soil-preparation,
/land-preparation/saline-soil-preparation

Pests (guides):
/pests/rice-insects, /pests/hanip-mites-and-aphids,
/pests/crop-pests-philippines, /pests/integrated-pest-management

Pests (the catalogue, one profile per pest):
/pests/asian-corn-borer, /pests/banana-aphid, /pests/banana-weevil,
/pests/bean-fly, /pests/brown-planthopper, /pests/cabbage-webworm,
/pests/cacao-pod-borer, /pests/cocolisap, /pests/coconut-leaf-beetle,
/pests/coconut-rhinoceros-beetle, /pests/coffee-berry-borer,
/pests/corn-earworm, /pests/corn-planthopper, /pests/cutworm,
/pests/diamondback-moth, /pests/eggplant-fruit-and-shoot-borer,
/pests/eggplant-leafhopper, /pests/fall-armyworm,
/pests/golden-apple-snail, /pests/green-leafhopper, /pests/leafminer,
/pests/legume-pod-borer, /pests/mango-cecid-fly, /pests/mango-leafhopper,
/pests/mango-pulp-weevil, /pests/mealybug, /pests/melon-fly,
/pests/mole-cricket, /pests/onion-armyworm, /pests/oriental-fruit-fly,
/pests/red-palm-weevil, /pests/rice-armyworm, /pests/rice-birds,
/pests/rice-black-bug, /pests/rice-bug, /pests/rice-caseworm,
/pests/rice-field-rats, /pests/rice-hispa,
/pests/rice-leaffolder, /pests/rice-stem-borer, /pests/rice-whorl-maggot,
/pests/squash-beetle, /pests/thrips, /pests/white-grub,
/pests/whitebacked-planthopper, /pests/whitefly

Diseases (guides):
/diseases/plant-diseases-philippines, /diseases/rice-diseases

Diseases (the catalogue, one profile per disease):
/diseases/anthracnose, /diseases/bacterial-leaf-blight,
/diseases/bacterial-leaf-streak, /diseases/bacterial-wilt,
/diseases/bakanae, /diseases/banana-bunchy-top,
/diseases/banded-leaf-and-sheath-blight, /diseases/black-rot,
/diseases/black-sigatoka, /diseases/cacao-black-pod,
/diseases/cadang-cadang, /diseases/cercospora-leaf-spot,
/diseases/citrus-greening, /diseases/clubroot, /diseases/coconut-bud-rot,
/diseases/coffee-leaf-rust, /diseases/corn-downy-mildew,
/diseases/corn-ear-rot, /diseases/corn-rust, /diseases/corn-stalk-rot,
/diseases/damping-off, /diseases/downy-mildew, /diseases/early-blight,
/diseases/fusarium-wilt, /diseases/late-blight, /diseases/moko-disease,
/diseases/narrow-brown-leaf-spot, /diseases/northern-corn-leaf-blight,
/diseases/papaya-ringspot, /diseases/powdery-mildew,
/diseases/purple-blotch, /diseases/rice-blast, /diseases/rice-brown-spot,
/diseases/rice-false-smut, /diseases/rice-grassy-stunt,
/diseases/rice-ragged-stunt, /diseases/rice-sheath-rot,
/diseases/rice-stem-rot, /diseases/rice-tungro,
/diseases/root-knot-nematode, /diseases/sheath-blight,
/diseases/soft-rot, /diseases/tomato-leaf-curl

Weeds (guides):
/weeds/weed-management-in-rice, /weeds/herbicides-for-rice-weeds,
/weeds/types-of-weeds, /weeds/common-weeds-philippines

Weeds (the catalogue, one profile per weed of rice):
/weeds/alyce-clover, /weeds/ammannia-baccifera,
/weeds/asian-spiderflower, /weeds/balloon-vine, /weeds/barnyard-grass,
/weeds/basilicum-polystachyon, /weeds/benghal-dayflower,
/weeds/bermuda-grass, /weeds/carabao-grass, /weeds/chamber-bitter,
/weeds/chinese-sprangletop, /weeds/climbing-dayflower,
/weeds/corchorus-aestuans, /weeds/creeping-water-primrose,
/weeds/crowfoot-grass, /weeds/cutleaf-groundcherry,
/weeds/cyperus-compactus, /weeds/cyperus-compressus,
/weeds/cyperus-digitatus, /weeds/cyperus-distans, /weeds/cyperus-haspan,
/weeds/cyperus-imbricatus, /weeds/doveweed,
/weeds/echinochloa-glabrescens, /weeds/eclipta-zippeliana,
/weeds/false-daisy, /weeds/forked-fimbry, /weeds/fringed-spiderflower,
/weeds/giant-bulrush, /weeds/giant-salvinia,
/weeds/giant-sensitive-plant, /weeds/globe-fringerush, /weeds/goosegrass,
/weeds/gooseweed, /weeds/hedyotis-biflora, /weeds/hedyotis-corymbosa,
/weeds/hedyotis-diffusa, /weeds/horse-purslane,
/weeds/hydrolea-zeylanica, /weeds/indian-heliotrope,
/weeds/indian-jointvetch, /weeds/ischaemum-rugosum, /weeds/jungle-rice,
/weeds/kangkong-weed, /weeds/knotgrass, /weeds/lindernia-antipoda,
/weeds/lindernia-procumbens, /weeds/littlebell,
/weeds/ludwigia-decurrens, /weeds/ludwigia-hyssopifolia,
/weeds/ludwigia-octovalvis, /weeds/ludwigia-perennis, /weeds/makahiya,
/weeds/malachra-capitata, /weeds/malachra-fasciata,
/weeds/melochia-concatenata, /weeds/merremia-emarginata,
/weeds/monochoria-vaginalis, /weeds/paspalum-scrobiculatum,
/weeds/phyllanthus-debilis, /weeds/purple-nutsedge, /weeds/purslane,
/weeds/rice-flatsedge, /weeds/saluyot-weed, /weeds/scirpus-juncoides,
/weeds/sessile-joyweed, /weeds/slender-amaranth,
/weeds/smallflower-umbrella-sedge, /weeds/southern-crabgrass,
/weeds/southern-cutgrass, /weeds/sphaeranthus-africanus,
/weeds/spiny-amaranth, /weeds/texasweed, /weeds/torpedo-grass,
/weeds/valley-redstem, /weeds/water-clover, /weeds/water-hyacinth,
/weeds/water-lettuce, /weeds/weedy-rice, /weeds/wild-bushbean,
/weeds/yellow-velvetleaf

Blog:
/blog/urea-fertilizer, /blog/complete-fertilizer-14-14-14,
/blog/16-20-0-fertilizer, /blog/ammonium-sulfate-21-0-0,
/blog/potash-fertilizer, /blog/foliar-fertilizer,
/blog/organic-fertilizer-examples, /blog/inorganic-fertilizer-examples,
/blog/fertilizer-calculation, /blog/fertilizer-application-methods,
/blog/fertilizer-for-rice, /blog/fertilizer-for-plants,
/blog/fertilizer-brands-and-dealers, /blog/fertilizer-and-pesticide-authority,
/blog/rice-insecticides-alika-virtako-chess,
/blog/karate-cymbush-selecron-insecticides, /blog/fungicides,
/blog/ant-bait-and-termiticides, /blog/alamat-ng-palay, /blog/alamat-ng-mais,
/blog/farm-words-in-tagalog, /blog/palay-price-philippines,
/blog/palayan-nueva-ecija, /blog/ani-meaning,
/blog/agriculture-in-the-philippine-economy, /blog/agricultural-engineer-career,
/blog/farm-planning-app-philippines, /blog/farm-app-for-vegetable-growers,
/blog/crop-disease-diagnosis-app,
/blog/plant-disease-detection-for-fruit-growers,
/blog/farm-labor-tracking-app, /blog/farm-expense-management-software,
/blog/crop-growth-stage-monitoring,
/blog/crop-monitoring-for-vegetable-farmers,
/blog/filipino-farmer-community-online,
/blog/online-marketplace-for-farmers-philippines,
/blog/increase-rice-yield-per-hectare,
/blog/increase-corn-yield-per-hectare,
/blog/fertilizer-for-wet-season-rice, /blog/bags-of-fertilizer-per-hectare,
/blog/fertilizer-calculator-app, /blog/nutrient-deficiency-in-rice,
/blog/lower-fertilizer-cost, /blog/fertilizer-for-vegetables-philippines,
/blog/fertilizer-timing-by-growth-stage, /blog/season-fertilizer-plan,
/blog/best-time-to-plant-rice-philippines,
/blog/what-crop-to-plant-this-season, /blog/best-rice-variety-for-my-area,
/blog/how-to-make-a-cropping-calendar, /blog/staggered-planting-schedule,
/blog/el-nino-la-nina-farming-tips, /blog/typhoon-preparation-for-farmers,
/blog/free-farm-app-philippines, /blog/farm-app-without-internet,
/blog/tagalog-farm-app, /blog/identify-rice-pests-from-a-photo,
/blog/pest-or-disease-how-to-tell, /blog/early-pest-detection,
/blog/yellow-rice-leaves, /blog/ask-an-agriculturist-online,
/blog/ai-farm-advice-accuracy, /blog/avoid-buying-the-wrong-pesticide,
/blog/monitor-crop-health-without-a-drone,
/blog/satellite-crop-monitoring-philippines,
/blog/cost-of-producing-rice-per-hectare, /blog/farm-profitability,
/blog/farm-record-keeping, /blog/farm-workers-wages,
/blog/share-the-farm-plan-with-workers, /blog/farm-inventory-tracking,
/blog/farm-cash-flow, /blog/manage-a-farm-remotely,
/blog/farm-records-for-loans-and-insurance, /blog/weather-app-for-farmers,
/blog/rain-before-spraying, /blog/track-typhoons-near-my-farm,
/blog/start-farming-with-no-experience, /blog/small-farm-ideas-philippines,
/blog/modern-farming-techniques, /blog/precision-agriculture-philippines,
/blog/what-to-do-on-my-farm-today, /blog/ai-for-filipino-farmers,
/blog/digital-farming-tools, /blog/farm-management-app-philippines,
/blog/reduce-crop-losses,
/blog/plant-disease-identification-app, /blog/app-to-identify-plant-problems,
/blog/farm-management-software, /blog/farm-record-keeping-app, /blog/anee-io-review,
/blog/can-anee-io-increase-my-yield,
/blog/alitangya-in-english, /blog/insecticide-for-rice-bug, /blog/atangya-sa-palay,
/blog/best-fertilizer-for-palay, /blog/fertilizer-store-near-me,
/blog/fertilizer-price-philippines, /blog/fertilizer-subsidy-philippines,
/blog/npk-ratio-for-rice, /blog/balanced-fertilization-for-rice,
/blog/micronutrients-for-rice, /blog/fertilizer-for-rice-tillering,
/blog/fertilizer-for-rice-grain-filling,
/blog/organic-vs-inorganic-fertilizer, /blog/fertilizer-for-sandy-soil,
/blog/rice-growth-enhancers, /blog/what-is-fertilizer,
/blog/fertilizer-for-tomatoes, /blog/fertilizer-for-fruit-trees,
/blog/organic-fertilizer-for-pechay, /blog/fertilizer-for-orchids,
/blog/rice-farming-app, /blog/farm-app-for-android,
/blog/farm-management-software-cost, /blog/digitize-farm-records,
/blog/crop-yield-forecasting, /blog/farm-app-for-livestock-and-crops,
/blog/farm-sensors-philippines, /blog/multiple-cropping,
/blog/palayisdaan, /blog/palay-drying,
/blog/palay-drawing, /blog/soil-erosion, /blog/irrigation-systems,
/blog/organic-farming-philippines, /blog/problems-in-agriculture, /blog/no-till-farming,
/blog/humus-soil, /blog/fruit-and-vegetable-storage, /blog/potato-tuber,
/blog/transplanting-meaning, /blog/integrated-farming-system,
/blog/agricultural-technology, /blog/native-plow,
/blog/fertilizer-for-flowering-plants, /blog/why-fertilizer-is-important,
/blog/crop-planting, /blog/corn-scientific-name, /blog/top-dressing-fertilizer,
/blog/osmocote-fertilizer, /blog/chicken-dung-as-fertilizer,
/blog/eggshell-as-fertilizer, /blog/organic-fertilizer-benefits,
/blog/fertilizer-in-tagalog, /blog/fertilizer-high-in-phosphorus,
/blog/ammonium-nitrate-fertilizer, /blog/hybrid-rice,
/blog/when-fertilization-occurs, /blog/palay-seedlings, /blog/crop-yield,
/blog/vegetable-farming, /blog/soil-degradation, /blog/drip-irrigation-system,
/blog/how-to-increase-crop-yield, /blog/how-to-increase-vegetable-yield,
/blog/drought-resistant-crops, /blog/lodging-in-rice, /blog/crop-protection,
/blog/climate-resilient-agriculture, /blog/best-guide-to-increase-crop-yield

Filipino twins of English guides (2026-11-23, `SitePages::TWINS` links each pair
with a language switch): /blog/paano-pataasin-ang-ani,
/blog/paano-pataasin-ang-ani-ng-palay, /blog/paano-pataasin-ang-ani-ng-mais,
/blog/paano-pataasin-ang-ani-ng-gulay, /blog/pananim-na-matibay-sa-tagtuyot,
/blog/pagdapa-ng-palay, /blog/proteksyon-ng-pananim,
/blog/paghahanda-ng-bukid-sa-kalamidad,
/blog/kaya-ba-ng-anee-io-na-pataasin-ang-ani

## 9. Keywords per page

`keywords_by_page.json` lists, for every page, the keywords from the owner's
keyword research (every CSV in Downloads/keywords plus the first list, mapped
in `keyword_map.py`; the few left out on purpose are in
`keywords_skipped.json` with the reason) that must appear on it. The one marked `*` is a keyword this
page is the main home for; the rest are keywords whose main home is another
page but which also belong here. Every listed keyword must appear on the page
at least once, naturally and grammatically: all of its words inside one
sentence, a heading, a list item or an FAQ answer (word order may change so
the sentence reads right, e.g. "fertilizer urea" as "urea fertilizer"). Put
the page's own keywords (and the focus keyphrase) in the title, headings and
first paragraph; put the others where they fit, usually with a link to their
main page. `python database/site-pages/check.py --coverage` shows which
keywords are still missing across the site.

Put the page's `keywords` field to the list of keywords you used.
