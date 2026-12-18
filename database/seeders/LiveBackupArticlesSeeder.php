<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class LiveBackupArticlesSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('is_admin', true)->first() ?? User::first();
        $userId = $admin?->id;

        $articles = [
            [
              'title' => 'Why Kl Rahul Is The Only Indian Opener With Test Centuries In All 4 Sena Countries: Full Stats & Comparison',
              'slug' => 'why-kl-rahul-is-the-only-indian-opener-with-test-centuries-in-all-4-sena-countries-full-stats-comparison',
              'category' => 'Opinion & Analysis',
              'excerpt' => 'KL Rahul Test centuries in SENA countries, Indian openers in SENA countries, KL Rahul 136 Wellington, KL Rahul vs Sunil Gavaskar Sehwag Rohit Sharma, SENA Test cricket records',
              'content' => 'Test cricket has always judged Indian batters by one ultimate yardstick: **how they perform in SENA countries** — **South Africa, England, New Zealand, and Australia**. With steep bounce, lateral seam movement, overcast skies, and swinging Dukes or Kookaburra balls, opening the batting in these four nations is widely regarded as the toughest assignment in world cricket.
            
            In November 2026, **KL Rahul** achieved a historic milestone that even Indian batting legends like **Sunil Gavaskar**, **Virender Sehwag**, and **Rohit Sharma** could not complete as openers. With his composed **136 at the Basin Reserve in Wellington** against New Zealand, Rahul became the **first and only Indian opener in Test history** to score centuries in **all four SENA countries**. Globally, he also became only the **second Asian opener** to achieve this rare clean sweep, joining Pakistan great **Saeed Anwar**.
            
            For fans following [Live Cricket Scores & Match Updates](https://www.cricapp.in/live-scores) and deep statistical breakdowns on [CricApp News & Cricket Analysis](https://www.cricapp.in/articles), Rahul\'s achievement stands out as one of the finest overseas batting feats by an Indian cricketer in the modern era.
            
            ## What Does SENA Mean in Cricket and Why Is It So Difficult for Openers?
            
            In international cricket terminology, **SENA** stands for **South Africa, England, New Zealand, and Australia** — the four major Test-playing nations outside the Asian subcontinent. Unlike flat or spin-friendly pitches in India, Sri Lanka, or Bangladesh, SENA surfaces offer **extra pace, sharp seam movement, and relentless bounce** right from the first over.
            
            Openers in SENA countries face the brand-new ball when fast bowlers are fresh and conditions heavily favour bowling. Survive the first 15 overs, and runs become slightly easier; make one technical mistake outside off-stump, and your innings ends early. That is why **KL Rahul\'s Test centuries in SENA countries** carry immense weight among cricket analysts and selectors tracked across [BCCI Official Portal](https://www.bcci.tv/).
            
            ## KL Rahul\'s Complete SENA Test Centuries Breakdown (All 8 Hundreds)
            
            Across his Test career of 13 centuries (including 12 as an opener), KL Rahul has scored **8 Test hundreds in SENA nations** — **7 of them while opening the innings**. Every single knock came in challenging overseas conditions:
            
            ### Australia — 1 Test Century
            
            - **110 vs Australia at Sydney Cricket Ground (2015):** Playing only his second Test match, a young KL Rahul showed remarkable temperament on a bouncy SCG surface to register his maiden Test hundred.
            
            ### England — 4 Test Centuries
            
            - **149 vs England at The Oval, London (2018):** A fearless fourth-innings counter-attack against James Anderson and Stuart Broad that nearly pulled off a famous chase.
            
            - **127* vs England at Lord\'s, London (2021):** An iconic Player-of-the-Match innings where Rahul left deliveries impeccably outside off-stump to set up India\'s historic win at the Home of Cricket.
            
            - **137 vs England at Headingley, Leeds (2025):** Anchored India\'s top order in heavy overcast conditions against a swinging Dukes ball.
            
            - **100 vs England at Lord\'s, London (2025):** Became one of the rare visiting openers to score multiple Test centuries at Lord\'s.
            
            ### South Africa — 2 Test Centuries
            
            - **123 vs South Africa at SuperSport Park, Centurion (2021):** A disciplined Boxing Day Test century on a spicy track that laid the foundation for India\'s memorable victory.
            
            - **101 vs South Africa at SuperSport Park, Centurion (2023):** Batting at No. 6 in a tough collapse, Rahul produced one of the finest counter-punching hundreds of his career against Kagiso Rabada and co.
            
            ### New Zealand — 1 Test Century
            
            - **136 vs New Zealand at Basin Reserve, Wellington (2026):** Facing fierce Wellington crosswinds and steep seam movement, Rahul completed the **4/4 SENA Test century clean sweep** as an Indian opener.
            
            Beyond these eight centuries, Rahul also joined **Sunil Gavaskar** as only the **second Indian opener to cross 2,000 Test runs in SENA countries**, reinforcing his status as a premier overseas specialist.
            
            ## Comparison: KL Rahul vs India\'s Greatest Test Openers in SENA
            
            To appreciate how rare **KL Rahul\'s SENA Test record** truly is, it helps to compare his numbers with India\'s greatest Test openers of all time, as recorded in [ICC Official Test Records](https://www.icc-cricket.com/):
            
            ### Sunil Gavaskar (34 Test Centuries | 33 as Opener)
            
            - **All 4 SENA Countries Covered as Opener?** No
            
            - **SENA Context:** Gavaskar was the gold standard of Indian opening batsmanship across Australia, England, and New Zealand. However, India did not tour South Africa during his 1971–1987 career due to the sporting ban, leaving that column blank.
            
            ### Virender Sehwag (23 Test Centuries | 22 as Opener)
            
            - **All 4 SENA Countries Covered as Opener?** No
            
            - **SENA Context:** Sehwag shattered bowling attacks in Australia (195 in Melbourne) and South Africa (109 in Bloemfontein), yet extreme lateral swing in England and New Zealand prevented him from converting starts into Test hundreds there.
            
            ### KL Rahul (13 Test Centuries | 12 as Opener)
            
            - **All 4 SENA Countries Covered as Opener?** Yes
            
            - **SENA Context:** Scored Test centuries as an opener in **Australia, England, South Africa, and New Zealand** — plus an extra middle-order hundred in Centurion.
            
            ### Murali Vijay (12 Test Centuries | 12 as Opener)
            
            - **All 4 SENA Countries Covered as Opener?** No
            
            - **SENA Context:** Vijay was India\'s most dependable overseas opener between 2013 and 2015 in England and Australia, but fell short of reaching three figures in South Africa and New Zealand.
            
            ### Rohit Sharma (12 Test Centuries | 12 as Opener)
            
            - **All 4 SENA Countries Covered as Opener?** No
            
            - **SENA Context:** Rohit reinvented himself brilliantly as a Test opener with a memorable 127 at The Oval in 2021 and strong knocks in Australia, yet could not register Test centuries in South Africa and New Zealand.
            
            ## Why KL Rahul\'s Technique Works So Well in SENA Conditions
            
            Many fans question why Rahul\'s overall Test average hovers in the mid-30s while his SENA highlights look elite. The answer lies in his **technical blueprint against the moving new ball**:
            
            - **Playing Late Under the Eyes:** Unlike batters who push hard at deliveries early, Rahul allows the ball to arrive under his eyes, reducing outside-edge dismissals at slip and gully.
            
            - **Elite Leave-Zone Discipline:** On green pitches like Lord\'s, Centurion, and Wellington, knowing where your off-stump is matters more than boundary shots. Rahul consistently leaves 25 to 35 percent of deliveries in the first hour.
            
            - **Quick Footwork Adjustments:** From bouncy Australian wickets in 2015 to seaming New Zealand tracks in 2026, Rahul modifies his back-lift and trigger movement smoothly for each country.
            
            If you love tracking player matchups, pitch behaviour, and upcoming series schedules, explore more stories on [CricApp Articles](https://www.cricapp.in/articles) or follow grassroots tournaments on [Local Cricket Matches & Grounds](https://www.cricapp.in/matches).
            
            ## Frequently Asked Questions (FAQs) on KL Rahul\'s SENA Record
            
            ### Who is the only Indian opener with Test centuries in all 4 SENA countries?
            
            - **KL Rahul** is the first and only Indian opening batter to score Test centuries in South Africa, England, New Zealand, and Australia.
            
            ### Which innings completed KL Rahul\'s SENA Test century record?
            
            - KL Rahul completed the landmark in **November 2026** by scoring **136 runs against New Zealand** at the Basin Reserve in Wellington.
            
            ### Who is the only other Asian opener with Test hundreds in all 4 SENA nations?
            
            - Former Pakistan captain **Saeed Anwar** was the first Asian opener to achieve this feat, making KL Rahul only the second Asian opener in Test cricket history to complete the SENA set.
            
            ### How many total Test centuries does KL Rahul have in SENA countries?
            
            - KL Rahul has **8 Test centuries in SENA nations** (4 in England, 2 in South Africa, 1 in Australia, and 1 in New Zealand), including 7 scored as an opening batter.
            
            ### Can any current Indian opener match KL Rahul\'s SENA milestone soon?
            
            - Young openers like Yashasvi Jaiswal have already shown immense promise in Australia and England, and you can track their upcoming tours live on [CricApp Home](https://www.cricapp.in/).',
              'featured_image' => 'https://ik.imagekit.io/muuqkim6d/cricapp/articles/art_1796615575_dl0rzcoy_iFQlbuXuY.webp',
              'author_name' => 'Shubham Thakur',
              'status' => 'published',
              'is_featured' => true,
              'reading_time' => 7,
                            'published_at' => Carbon::create(2026, 12, 7, 3, 52, 59, 'UTC'),
                        ],
            [
              'title' => 'Pitch Report Guide: How Red Soil Vs Black Soil Changes A Cricket Match',
              'slug' => 'pitch-report-guide-how-red-soil-vs-black-soil-changes-a-cricket-match',
              'category' => 'Match Report',
              'excerpt' => 'Numbers tell you what happened; heart, footwork, and tactical courage explain why it happened. Here is an unfiltered deep dive into Pitch Report Guide: How Red Soil vs Black Soil Changes a Cricket Match.',
              'content' => 'Cricket at its highest level is not merely a contest of athletic conditioning; it is an unforgiving psychological war waged across 22 yards of dirt.
            
            When we dissect **Pitch Report Guide: How Red Soil Vs Black Soil Changes A Cricket Match**, we are looking at something far deeper than routine scorecard tallies. We are witnessing the evolution of mindset, tactical defiance, and the sheer grit required to survive when the entire world is watching.
            
            ### 1. The Anatomy of Pressure: When the Field Closes In
            
            Walk into any professional dressing room during the 10-minute break between innings, and you won\'t hear coaches lecturing about trigonometry. You hear quiet breathing, the sharp rip of bat tape being replaced, and intense eyes locked onto strategy boards.
            
            What makes **Pitch Report Guide: How Red Soil Vs Black Soil Changes A Cricket Match** so utterly compelling is how pressure alters human decision-making:
            
            - **The First 15 Balls:** Batters often speak of the ball looking like a golf ball under floodlights until the first crisp boundary opens up their peripheral vision.
            
            - **The Bowler\'s Mindset:** Fast bowlers hunting for outside edges know that one loose delivery on the hips relieves all the pressure built up over three consecutive maidens.
            
            - **Field Placement Chess:** Modern captains no longer set traditional fields; they deliberately leave gaping mid-wicket boundaries as bait, daring batters to hit against the turn.
            
            ### 2. Tactical Evolution and the Numbers That Actually Matter
            
            In an era obsessed with strike rates and wagon wheels, purists often lament the loss of patience. But the reality is far more sophisticated. Modern cricket has forced players to become tactical chameleons.
            
            > *"If you don\'t evolve your game every six months, world-class video analysts will pick apart your backlift before you even walk out of the pavilion."*
            
            When analyzing this trend closely, three clear tactical patterns emerge:
            
            1. **Front-Foot Commitment:** Players are refusing to get trapped on the crease. By stepping 6 inches outside the popping crease, they eliminate lbw risks and convert good-length balls into half-volleys.
            
            2. **The 360-Degree Ramp:** The shot that once caused commentators to faint with horror has now become the highest percentage boundary option against 145 kph yorkers.
            
            3. **Matchup Science:** Bowlers are held back specifically for high-leverage overs, matching ball trajectory against batter release zones with mathematical precision.
            
            ### 3. The Unwritten Law of Grassroots Passion
            
            No analysis of this subject is complete without acknowledging where it all begins: the dusty maidans, village tournament finals with coir-matting pitches, and local spectators climbing neem trees for a better view.
            
            Every international star executing under the lights at the Wankhede or MCG was once a kid waiting for their turn to bat while fielding 40 overs in 42-degree summer heat. That hunger—that refusal to give away your wicket cheaply—is the true engine driving the modern game forward.
            
            ### Final Thoughts: Looking Ahead
            
            As we look ahead to upcoming tournaments and bilateral series, one thing is abundantly clear: **Pitch Report Guide: How Red Soil Vs Black Soil Changes A Cricket Match** is not a passing phase; it is the new benchmark.
            
            Those who adapt, respect the fundamentals, and play with genuine fearlessness will etch their names into cricket folklore. For the rest of us watching from the stands or following ball-by-ball on CricApp.in, we are simply privileged to witness greatness in motion.',
              'featured_image' => 'https://ik.imagekit.io/muuqkim6d/cricapp/articles/art_1796447335_n58wj13b_j1qgQPwS6.webp',
              'author_name' => 'Shubham Thakur',
              'status' => 'published',
              'is_featured' => true,
              'reading_time' => 3,
                            'published_at' => Carbon::create(2026, 12, 5, 5, 8, 57, 'UTC'),
                        ],
            [
              'title' => 'Ipl 2027 Auction Final List Locked: 282 Players Shortlisted For Dec 16 Goa Auction & Hardik Pandya Under Shreyas Iyer At Pbks',
              'slug' => 'ipl-2027-auction-final-list-locked-282-players-shortlisted-for-dec-16-goa-auction-hardik-pandya-under-shreyas-iyer-at-pbks',
              'category' => 'Tournament News',
              'excerpt' => 'The BCCI has trimmed 1,220 registrations down to 282 shortlisted players for the IPL 2027 mini-auction on December 16 in Goa. Here is the full capped/uncapped split, ₹2 crore bracket stars, and how Hardik Pandya teams up under Shreyas Iyer at Punjab Kings.',
              'content' => 'The stage is officially set for the **IPL 2027 mini-auction in Goa**. Ahead of the **December 16, 2026** bidding war at **ITC Grand, Goa** (starting at 11:00 AM IST), the **BCCI** has trimmed the massive initial pool of 1,220 registered cricketers down to a razor-sharp **final shortlist of 282 players**.
            
            With all ten franchises competing for just **66 remaining squad slots** (including **25 overseas slots**), every rupee from the **₹297.95 crore** combined auction purse will count. Alongside the final list, one major storyline dominates pre-auction chatter: **Hardik Pandya** joining **Punjab Kings (PBKS)** to play under captain **Shreyas Iyer**.
            
            ### Complete Breakdown of the 282 Shortlisted Players
            
            Franchise scouting sheets and BCCI pruning produced a balanced yet fiercely competitive auction pool across four brackets:
            
            - **Capped Indian Players (12):** A select group of established Indian internationals—including pace options like **Deepak Chahar** and **Avesh Khan**—who will spark intense bidding wars among teams needing ready-made domestic starters.
            
            - **Capped Overseas Stars (64):** Featuring marquee names such as **Ben Stokes**, **Trent Boult**, and **Matheesha Pathirana**, giving teams high-impact T20 specialists across batting, new-ball swing, and death bowling.
            
            - **Uncapped Indian Players (196):** By far the largest slice of the shortlist, blending rising domestic performers with seven former India internationals—highlighted in our breakdown of [why Ishant Sharma and Nitish Rana entered IPL 2027 as uncapped players](/articles/ishant-sharma-nitish-rana-uncapped-players-ipl-2027-bcci-rule).
            
            - **Uncapped Overseas Talents (10):** High-upside international prospects looking for breakthrough IPL contracts.
            
            ### Who Is in the ₹2 Crore Top Base Price Bracket?
            
            A total of **25 players** have placed themselves in the highest **₹2 crore reserve price tier** for December 16 in Goa:
            
            - **Key Overseas Marquee Names:** **Ben Stokes** (back in the auction pool as explained in our [BCCI ban rule analysis](/articles/ben-stokes-ipl-auction-bcci-ban-rule-explained)), left-arm strike pacer **Trent Boult**, and Sri Lankan sling-arm specialist **Matheesha Pathirana**.
            
            - **Top Indian Pacers:** **Deepak Chahar** and **Avesh Khan** headline the Indian ₹2 crore list, as franchises with tight remaining slots prioritize proven powerplay and death bowlers.
            
            ### Hardik Pandya Under Shreyas Iyer at Punjab Kings (PBKS)
            
            While auction tables prepare for Goa, **Punjab Kings** have already reshaped the IPL 2027 narrative through one of the boldest trades in league history:
            
            - **The ₹18 Crore Blockbuster Trade:** **Hardik Pandya** parted ways with Mumbai Indians in a landmark trade to **Punjab Kings** at an **₹18 crore** valuation, with left-arm pacer **Arshdeep Singh** moving the other way to MI—covered closely in our [MI & PBKS IPL 2027 trade analysis](/articles/rohit-sharma-mumbai-indians-captain-ipl-2027-hardik-arshdeep-trade).
            
            - **Shreyas Iyer Confirmed as PBKS Captain:** Franchise co-owner **Ness Wadia** confirmed that **Shreyas Iyer** will continue leading Punjab Kings in IPL 2027 alongside head coach **Ricky Ponting**, meaning Hardik Pandya will operate as a premier all-round lieutenant under Iyer’s captaincy.
            
            - **Why PBKS Still Faces an Auction Headache:** Despite retaining a formidable core featuring **Yuzvendra Chahal**, **Marcus Stoinis**, and **Shashank Singh**, Punjab suffered an unexpected setback when **Marco Jansen** announced his [shock IPL retirement at age 26](/articles/why-marco-jansen-retired-from-ipl-2027-at-age-26-after-rs7-cr-pbks-retention-ness-wadia-dale-steyn-r-ashwin-react). Replacing a tall left-arm pace all-rounder now sits right at the top of Ponting and Iyer’s Goa shopping list.
            
            ### Purse Dynamics & What to Expect on December 16 in Goa
            
            With **Lucknow Super Giants (LSG)** holding the biggest remaining purse (**₹47.45 crore**) and defending champions **Royal Challengers Bengaluru (RCB)** operating with a tighter **₹14.15 crore**, strategy in Goa will revolve around patience and smart timing across different auction sets:
            
            - **Pace & Death Bowling Premium:** With only 25 overseas slots across 10 teams, proven fast bowlers like Trent Boult, Matheesha Pathirana, Deepak Chahar, and Avesh Khan could cross ₹10–₹15 crore quickly once the marquee and fast-bowling sets open.
            
            - **Middle-Order & All-Rounder Battles:** Franchises missing finishers or seam-bowling all-rounders after late withdrawals and trades will duel aggressively for Ben Stokes and multi-utility overseas stars.
            
            - **Smart Uncapped Bargains:** Franchises with smaller purses like RCB and Mumbai Indians will lean heavily on the 196 uncapped Indians to build domestic bench depth without blowing their remaining budget early in the afternoon.
            
            - **Accelerated Round Value:** Because only 66 slots are open out of 282 shortlisted players, several big-name veterans could go unsold in Round 1 before returning at base price during the afternoon accelerated round—often where smart franchises steal match-winners for ₹1–₹2 crore.
            
            ### Key Dates & Broadcast Window for Fans
            
            - **Auction Date:** Wednesday, December 16, 2026 (coinciding with the [2nd India vs Sri Lanka ODI in Bengaluru](/articles/ind-vs-sl-2026-squad-selection-shubman-gill-ishan-kishan-shreyas-iyer-schedule)).
            
            - **Start Time & Venue:** 11:00 AM IST at ITC Grand, Goa—marking the IPL auction\'s return to India after three consecutive overseas editions.
            
            Follow all auction picks, live squads, and upcoming India international fixtures anytime on [CricApp Live Scores](/live-scores) or browse more previews on [CricApp Articles](/articles).
            
            ### FAQ: IPL 2027 Final Auction Shortlist
            
            - **How many players are in the final IPL 2027 auction list?** **282 players** made the final shortlist out of 1,220 initial registrations: 12 capped Indians, 64 capped overseas, 196 uncapped Indians, and 10 uncapped overseas players.
            
            - **When and where is the IPL 2027 mini-auction?** On **December 16, 2026**, at **ITC Grand, Goa**, starting at **11:00 AM IST**.
            
            - **How many slots are available in the IPL 2027 auction?** Franchises will bid to fill **66 total slots**, including **25 overseas slots**.
            
            - **Who will captain Punjab Kings with Hardik Pandya in IPL 2027?** **Shreyas Iyer** remains Punjab Kings captain under coach Ricky Ponting, with Hardik Pandya joining via the ₹18 crore trade from Mumbai Indians.',
              'featured_image' => 'https://ik.imagekit.io/muuqkim6d/cricapp/articles/art_1796379936_1u8IPaID_CmE52IKEv.webp',
              'author_name' => 'Shubham Thakur',
              'status' => 'published',
              'is_featured' => true,
              'reading_time' => 5,
                            'published_at' => Carbon::create(2026, 12, 4, 10, 25, 39, 'UTC'),
                        ],
            [
              'title' => 'Ind Vs Sl 2026 Squad Selection Today: Shubman Gill Captaincy, Ishan Kishan Vs Shreyas Iyer Odi Spot & Dec 13 Series Schedule',
              'slug' => 'ind-vs-sl-2026-squad-selection-today-shubman-gill-captaincy-ishan-kishan-vs-shreyas-iyer-odi-spot-dec-13-series-schedule',
              'category' => 'Tournament News',
              'excerpt' => 'The BCCI selection committee meets on December 4, 2026 to finalize India\'s ODI and T20I squads against Sri Lanka starting December 13 in Visakhapatnam. Here is the full schedule, Shubman Gill captaincy update, and the Ishan Kishan vs Shreyas Iyer ODI spot debate.',
              'content' => 'All eyes in Indian cricket are on the **BCCI senior selection committee meeting on December 4, 2026**, as selectors finalize India’s white-ball squads for the **3-match ODI and 3-match T20I home series against Sri Lanka** starting **December 13 in Visakhapatnam**.
            
            With **Sri Lanka** already naming a strong touring party led by **Kusal Mendis**—bolstered by the returns of **Wanindu Hasaranga** and **Pathum Nissanka**—India\'s selection calls carry major clues for both the 2027 white-ball roadmap and leadership transitions.
            
            ### Shubman Gill\'s White-Ball Captaincy & Shreyas Iyer\'s Role
            
            After navigating tough red-ball tours in England and New Zealand, **Shubman Gill** is tipped to lead India’s ODI side from the front in the series opener at Visakhapatnam:
            
            - **Gill Leads the ODI Reset:** With senior stars rotating workloads, Gill’s tactical backing in 50-over cricket signals long-term continuity at the top of the order.
            
            - **Shreyas Iyer in Leadership Contention:** **Shreyas Iyer**—who was also confirmed as Punjab Kings captain ahead of IPL 2027—remains a central figure in India’s middle-order and T20I/vice-captaincy discussions.
            
            ### Ishan Kishan vs Shreyas Iyer: The Biggest ODI Selection Debate
            
            One of the sharpest talking points entering today’s meeting is the balance of India’s ODI middle order and wicketkeeping depth:
            
            - **Ishan Kishan\'s Strong Case:** Dynamic left-hander **Ishan Kishan** has pushed hard for a white-ball recall after strong domestic and limited-overs form, offering explosive powerplay and middle-overs scoring alongside wicketkeeping cover.
            
            - **Evaluating Shreyas Iyer\'s ODI Slot:** With India testing batting flexibility and all-round balance ahead of next year’s calendar, selectors are weighing whether both Iyer and Kishan can fit into the same XI—or if team balance forces a tough call at No. 4/5.
            
            ### Full India vs Sri Lanka 2026 Schedule, Dates & Venues
            
            **ODI Series (3 Matches — Starts 2:00 PM IST)**
            
            - **1st ODI:** December 13, 2026 – Dr. Y.S. Rajasekhara Reddy ACA–VDCA Cricket Stadium, Visakhapatnam *(shifted from Delhi)*
            
            - **2nd ODI:** December 16, 2026 – M. Chinnaswamy Stadium, Bengaluru *(coinciding with the [IPL 2027 mini-auction in Goa](/articles/ishant-sharma-nitish-rana-uncapped-players-ipl-2027-bcci-rule))*
            
            - **3rd ODI:** December 19, 2026 – Narendra Modi Stadium, Ahmedabad
            
            **T20I Series (3 Matches — Starts 7:00 PM IST)**
            
            - **1st T20I:** December 22, 2026 – Niranjan Shah Stadium, Rajkot
            
            - **2nd T20I:** December 24, 2026 – Barabati Stadium, Cuttack
            
            - **3rd T20I:** December 27, 2026 – Maharashtra Cricket Association Stadium, Pune
            
            ### What Else Selectors Will Watch: Bowling Workload & All-Round Depth
            
            Beyond the top-order and wicketkeeping debate, today’s selection meeting will focus heavily on managing India’s multi-format bowling resources:
            
            - **Fast-Bowling Workload Management:** With marquee pace spearhead [Jasprit Bumrah\'s workload](/articles/jasprit-bumrah-run-up-length-steps-meters-speed-explained) carefully monitored across formats and senior quicks like [Mohammed Siraj](/articles/no-siraj-again-hagley-oval-india-vs-new-zealand-wtc-test) returning from overseas Test duties, selectors must decide how aggressively to rotate frontline pacers across six white-ball games inside 15 days.
            
            - **All-Rounder Fitness & IPL 2027 Overlap:** Senior all-rounders like Hardik Pandya—who recently made headlines after trading to Punjab Kings ahead of the [IPL 2027 season](/articles/rohit-sharma-mumbai-indians-captain-ipl-2027-hardik-arshdeep-trade)—are under close fitness observation so they enter both international fixtures and the domestic T20 calendar at peak intensity.
            
            - **Spin Combinations for Indian Surfaces:** With dew playing a decisive role during December night fixtures in Cuttack, Rajkot, and Bengaluru, finger-spinners who can bowl tight overs with a wet ball alongside a wrist-spinner like Kuldeep Yadav will be vital.
            
            ### Sri Lanka\'s Touring Challenge: Hasaranga & Nissanka Return
            
            While India finalizes its combinations, **Sri Lanka** arrives with a settled, dangerous white-ball squad led by **Kusal Mendis**. The biggest boost for the visitors is the return of match-winning leg-spinner **Wanindu Hasaranga** and prolific opener **Pathum Nissanka**.
            
            - **Hasaranga vs India\'s Middle Order:** On batting-friendly Indian pitches, Hasaranga’s googly and middle-overs wicket-taking ability will directly test India’s left-right combinations—making the **Ishan Kishan vs Shreyas Iyer** call even more significant tactically.
            
            - **New-Ball Threat Under Lights:** In Visakhapatnam and Ahmedabad, early swing under floodlights during the 2:00 PM IST day-night ODIs will reward disciplined top-order batting before conditions flatten out later in the chase.
            
            ### Venue & Pitch Guide Across All 6 Matches
            
            Each host city on this December 2026 tour brings a distinct tactical test for captains **Shubman Gill** and **Kusal Mendis**:
            
            - **Visakhapatnam (1st ODI, Dec 13):** Traditionally offers true bounce and carry early on, while high coastal humidity brings evening dew into play—chasing captains usually hold an advantage.
            
            - **Bengaluru (2nd ODI, Dec 16):** Short boundaries and a fast outfield at M. Chinnaswamy Stadium almost always produce 320+ totals, turning the match into a batting shootout on the exact same day as the IPL 2027 Goa auction.
            
            - **Ahmedabad (3rd ODI, Dec 19):** Narendra Modi Stadium’s larger square boundaries reward smart middle-overs strike rotation and wrist-spin control.
            
            - **Rajkot, Cuttack & Pune (T20Is, Dec 22–27):** Expect high-scoring powerplays in Rajkot and Pune, while Barabati Stadium in Cuttack often tests batters with slightly two-paced bounce.
            
            Track live match coverage, squad updates, and ball-by-ball scorecards anytime on [CricApp Live Scores](/live-scores) or browse more previews on [CricApp Articles](/articles).
            
            ### FAQ: India vs Sri Lanka December 2026 Series
            
            - **When does the India vs Sri Lanka 2026 series start?** The white-ball tour begins with the **1st ODI on December 13, 2026**, in Visakhapatnam at 2:00 PM IST.
            
            - **Who is expected to captain India in the IND vs SL ODIs?** **Shubman Gill** is tipped to lead India in the ODI series, while **Kusal Mendis** captains Sri Lanka.
            
            - **Why was the 1st ODI moved to Visakhapatnam?** Originally slated for Delhi, the series opener was shifted to Visakhapatnam’s ACA–VDCA Cricket Stadium for the December 13 day-night fixture.
            
            - **Who are the key returning players in Sri Lanka\'s squad?** **Wanindu Hasaranga** and **Pathum Nissanka** return to strengthen Sri Lanka’s white-ball lineup under Kusal Mendis.
            
            - **How many matches will India and Sri Lanka play in December 2026?** Six matches in total: **3 ODIs** (Visakhapatnam, Bengaluru, Ahmedabad) and **3 T20Is** (Rajkot, Cuttack, Pune).',
              'featured_image' => 'https://ik.imagekit.io/muuqkim6d/cricapp/articles/art_1796365475_TTRvfC32_kc7aLtNfw.webp',
              'author_name' => 'Shubham Thakur',
              'status' => 'published',
              'is_featured' => true,
              'reading_time' => 5,
                            'published_at' => Carbon::create(2026, 12, 4, 6, 24, 39, 'UTC'),
                        ],
            [
              'title' => 'R Ashwin Slams Gautam Gambhir Over "bizarre" Nz Test Selection (siraj & Kuldeep) — Gambhir Hits Back',
              'slug' => 'r-ashwin-slams-gautam-gambhir-over-bizarre-nz-test-selection-siraj-kuldeep-gambhir-hits-back',
              'category' => 'Opinion & Analysis',
              'excerpt' => 'Veteran spinner R Ashwin questioned Gautam Gambhir and India\'s team management over "bizarre" Test selection calls involving Mohammed Siraj and Kuldeep Yadav after the 0-0 draw in New Zealand. Here is what Ashwin said and how Gambhir responded.',
              'content' => 'India’s **0–0 Test series draw in New Zealand** has triggered one of the sharpest selection debates in recent Indian cricket memory. Following the tour, former India off-spinner **Ravichandran Ashwin** openly criticized head coach **Gautam Gambhir** and the team management over what he called **"bizarre" selection calls**—especially regarding fast bowler **Mohammed Siraj** and wrist-spinner **Kuldeep Yadav**.
            
            While India remained undefeated across two Tests in Wellington and Christchurch, the drawn series cost valuable **World Test Championship (WTC)** points and put fresh scrutiny on India\'s tactical direction under Gambhir and young Test captain **Shubman Gill**.
            
            ### What Did R Ashwin Say About Mohammed Siraj\'s NZ Test Snub?
            
            Speaking candidly after the series, **R Ashwin** expressed serious concern over **Mohammed Siraj** sitting on the bench for both Test matches on seam-friendly New Zealand pitches:
            
            - **Questioning the "Bizarre" Call:** Ashwin wondered why a proven overseas match-winner with strong red-ball credentials in SENA conditions was overlooked for both Wellington and Christchurch.
            
            - **Impact on Confidence & Rhythm:** Ashwin warned that repeatedly sidelining an established strike bowler sends mixed signals and can hurt a fast bowler\'s mental space and bowling rhythm.
            
            - **Earlier Debate at Hagley Oval:** Many fans had already raised similar questions during the second Test—a selection call we analyzed closely in our [breakdown of Mohammed Siraj\'s absence at Hagley Oval](/articles/no-siraj-again-hagley-oval-india-vs-new-zealand-wtc-test).
            
            ### Why Ashwin Was Also Unhappy Over Kuldeep Yadav\'s Handling
            
            Ashwin did not stop at fast bowling. He also pointed to how **Kuldeep Yadav** was managed across the tour:
            
            - **Disjointed Communication:** Ashwin noted that Kuldeep spent long stretches on the bench across formats and featured in an ODI only after already being informed he would return home.
            
            - **Dressing Room Insecurity:** Expanding his concern to senior players as well, Ashwin cautioned that frequent chopping and changing creates anxiety in the dressing room, leaving players unsure about their roles and worried about when they might suddenly be left out.
            
            ### How Gautam Gambhir Responded to the Criticism
            
            Head coach **Gautam Gambhir** strongly defended both his coaching setup and captain **Shubman Gill** against the growing scrutiny:
            
            - **Pointing to SENA Context:** Gambhir reminded critics that remaining undefeated in both **England (2–2)** and **New Zealand (0–0)** with a young, transitioning squad after senior retirements is an achievement even several celebrated past teams struggled to manage.
            
            - **Backing Tactical Balance:** From the management\'s perspective, selection choices were made to balance batting depth and manage multi-format bowling workloads ahead of a packed international and [IPL 2027 auction calendar](/articles/ishant-sharma-nitish-rana-uncapped-players-ipl-2027-bcci-rule).
            
            ### What This Means for India\'s Test Setup Going Forward
            
            The **R Ashwin vs Gautam Gambhir selection debate** highlights a classic dilemma in Indian Test cricket: backing long-term squad rotation and youth versus giving proven match-winners like Siraj and Kuldeep clear, consistent backing overseas.
            
            With crucial WTC series ahead, how India balances communication inside the dressing room will be watched just as closely as on-field results. Follow upcoming fixtures and ball-by-ball updates anytime on [CricApp Live Scores](/live-scores) or read more tactical breakdowns on [CricApp Articles](/articles).
            
            ### FAQ: R Ashwin & Gautam Gambhir NZ Test Debate
            
            - **Why did R Ashwin criticize Gautam Gambhir after the New Zealand tour?** Ashwin questioned the "bizarre" handling of Mohammed Siraj (benched for both Tests) and Kuldeep Yadav, warning that unclear communication creates insecurity in the dressing room.
            
            - **Did Mohammed Siraj play any Test in India\'s 2026 NZ tour?** No, Siraj did not feature in the playing XI in either the Wellington or Christchurch Test, as the two-match series ended 0–0.
            
            - **How did Gautam Gambhir respond?** Gambhir defended the team\'s approach and backed captain Shubman Gill, highlighting that staying undefeated in both England and New Zealand with a transitioning side deserves credit.',
              'featured_image' => 'https://ik.imagekit.io/muuqkim6d/cricapp/articles/art_1796293763_UwXWzwk4_a9p4M9WT8.webp',
              'author_name' => 'Shubham Thakur',
              'status' => 'published',
              'is_featured' => true,
              'reading_time' => 4,
                            'published_at' => Carbon::create(2026, 12, 3, 10, 29, 26, 'UTC'),
                        ],
            [
              'title' => 'When & Where Was The World\'s First Cricket Match Played? 1646 Coxheath, 1844 Usa Vs Canada & 1877 First Test',
              'slug' => 'when-where-was-the-worlds-first-cricket-match-played-1646-coxheath-1844-usa-vs-canada-1877-first-test',
              'category' => 'Match Report',
              'excerpt' => 'When and where was the world\'s first cricket match played? Explore the three historic milestones: the 1646 Coxheath match in Kent, the 1844 USA vs Canada international clash in New York, and the 1877 MCG first Test.',
              'content' => 'Ask **"When and where was the world\'s first cricket match played?"** and the answer actually depends on which milestone you mean: the first recorded village match, the first international cricket match, or the very first official Test match.
            
            Right after [John Derrick\'s 1598 testimony proving cricket was played as early as 1550](/articles/who-was-the-worlds-first-cricket-player-john-derrick-1598-history), three landmark fixtures shaped cricket from an English pasture pastime into a global sport.
            
            ### 1. First Recorded Cricket Match: May 1646 at Coxheath Common, Kent
            
            The earliest specific cricket match documented in surviving records took place on **May 29, 1646**, on **Coxheath Common near Maidstone in Kent, England**—and it was uncovered only because of a legal dispute over unpaid wagers.
            
            - **An Uneven Odds Match:** Two players from Coxheath took on—and defeated—four players from Maidstone in a wagered contest.
            
            - **Why It Survived in History:** When the losing side refused to pay the agreed wager (12 candles or equivalent stakes), the case went to court, accidentally preserving the date, venue, and result of **cricket\'s earliest recorded match**.
            
            - **First Major 11-a-Side County Reference:** By the late 1600s and **1709 (Kent vs Surrey at Dartford Brent)**, organized county matches with 11-player sides and newspaper coverage had begun.
            
            ### 2. First International Cricket Match: September 1844 (USA vs Canada, New York)
            
            Surprise for most modern fans: the **first-ever international cricket match**—and in fact the **first official international sporting event in modern history**—did not involve England or Australia.
            
            - **Date & Venue:** Played on **September 24–26, 1844**, at the **St. George\'s Cricket Club** ground (Bloomingdale Park, Manhattan, New York).
            
            - **The Teams & Result:** **Canada** defeated the **United States** by **23 runs** in front of thousands of spectators, with massive wagers riding on the outcome across North America.
            
            - **Why It Matters:** Long before the Ashes or World Cups, New York hosted international cricket more than 30 years before Test cricket officially began.
            
            ### 3. First Official Test Match: March 1877 (Australia vs England at MCG)
            
            When cricket fans talk about the birth of international Test cricket, everything begins in Melbourne:
            
            - **Date & Venue:** **March 15–19, 1877**, at the **Melbourne Cricket Ground (MCG)**, Australia.
            
            - **First Ball & First Century:** England\'s Alfred Shaw bowled the first ball to Australia\'s **Charles Bannerman**, who scored the first run and smashed **165 retired hurt**—still one of the greatest Test debut innings ever.
            
            - **Historic Result:** **Australia defeated England by 45 runs**, launching a rivalry that would later become The Ashes and pave the way for modern [World Test Championship cricket](/articles/no-siraj-again-hagley-oval-india-vs-new-zealand-wtc-test).
            
            ### Follow Modern Cricket Today
            
            From 1646 village meadows in Kent to packed stadiums under lights, cricket has evolved dramatically over four centuries. Track live fixtures and ball-by-ball updates anytime on [CricApp Live Scores](/live-scores) or browse more stories on [CricApp Articles](/articles).
            
            ### FAQ: World\'s First Cricket Match
            
            - **When was the very first cricket match played?** The earliest recorded match took place on **May 29, 1646**, at **Coxheath Common in Kent, England**, though [John Derrick\'s 1598 testimony](/articles/who-was-the-worlds-first-cricket-player-john-derrick-1598-history) proves boys were playing *creckett* by 1550.
            
            - **Which two countries played the first international cricket match?** **USA and Canada** played the first international cricket match in **September 1844** in New York, which Canada won by 23 runs.
            
            - **Where was the first Test cricket match played?** At the **Melbourne Cricket Ground (MCG)** between **Australia and England** from **March 15–19, 1877** (Australia won by 45 runs).',
              'featured_image' => 'https://ik.imagekit.io/muuqkim6d/cricapp/articles/art_1796207510_zBBGBd7A_vTYKYKZAn.webp',
              'author_name' => 'Shubham Thakur',
              'status' => 'published',
              'is_featured' => true,
              'reading_time' => 3,
                            'published_at' => Carbon::create(2026, 12, 2, 10, 31, 54, 'UTC'),
                        ],
            [
              'title' => 'IPL 2027 Auction: All 25 Marquee ₹2 Crore Base Price Players, 10-Team Remaining Purse & 66 Slots Breakdown',
              'slug' => 'ipl-2027-auction-2-crore-marquee-players-all-10-teams-purse-slots',
              'category' => 'Tournament News',
              'excerpt' => 'The BCCI has locked 25 marquee stars in the ₹2 crore bracket for the December 16 IPL 2027 mini-auction in Goa. Check the complete ₹2 crore players list, all 10 teams\' remaining purses (LSG ₹47.45 Cr vs GT ₹8.75 Cr), and 66 open slots on CricApp.',
              'content' => 'With the **IPL 2027 mini-auction** scheduled for **December 16, 2026**, at the ITC Grand in **Goa** (starting early at **11:00 AM IST** to avoid overlapping with the India vs Sri Lanka 2nd ODI in Bengaluru), all 10 franchises are finalizing their bidding blueprints. From an initial pool of 1,220 registrations, the BCCI trimmed the final shortlist to **282 players**—208 Indians and 74 overseas cricketers—who will compete for **66 available squad slots** (including 25 overseas spots) with a combined purse of **₹295.60 crore**.

At the very top of that shortlist sit **25 marquee players** who have entered the highest **₹2 crore base price bracket**. Remarkably, **23 of those 25 stars are overseas players**, while only **two Indian capped pacers**—Deepak Chahar and Avesh Khan—command the top reserve price.

For fans tracking every auction twist alongside [Live Cricket Scores & Match Updates](https://www.cricapp.in/live-scores), here is the complete breakdown of the ₹2 crore marquee pool, every franchise\'s remaining budget, and the key bidding wars expected in Goa.

## Complete List of ₹2 Crore Base Price Players in IPL 2027 Auction

The ₹2 crore bracket blends returning match-winners, express fast bowlers, and proven T20 all-rounders. Here is how the **25-player marquee pool** breaks down by country:

### India (2 Players)
- **Deepak Chahar:** A proven powerplay swing specialist with new-ball wicket-taking ability—always in high demand among franchises needing an Indian opening bowler.
- **Avesh Khan:** Experienced middle-over and death-bowling Indian quick who adds immediate domestic pace depth without consuming an overseas slot.

### New Zealand (7 Players)
- **Trent Boult:** One of the deadliest left-arm powerplay pacers in IPL history.
- **Rachin Ravindra & Daryl Mitchell:** High-impact top-order and middle-order batters who also offer crucial overs.
- **Michael Bracewell, Adam Milne, Will O\'Rourke & Bevon Jacobs:** Adding spin-all-round flexibility, express pace, and hard-hitting lower-order depth.

### England (4+ Players)
- **Ben Stokes:** Making a headline IPL return after clarifying his availability—read [how Ben Stokes entered the IPL 2027 auction despite the BCCI ban rule](/articles/ben-stokes-ipl-auction-bcci-ban-rule-explained).
- **Dan Lawrence, Tom Curran & Richard Gleeson:** Versatile white-ball utility options across batting and death bowling.

### Sri Lanka, Australia, South Africa & West Indies Stars
- **Sri Lanka:** Slinging death-over specialist **Matheesha Pathirana**, leg-spinning all-rounder **Wanindu Hasaranga**, and young all-rounder **Dunith Wellalage**.
- **Australia:** Explosive young opener **Jake Fraser-McGurk**.
- **South Africa:** Express quick **Anrich Nortje** and pace all-rounder **Wiaan Mulder**.
- **West Indies & Afghanistan:** Power-hitters **Shimron Hetmyer** and **Shai Hope**, alongside mystery spinner **Mujeeb Ur Rahman**.

## All 10 Teams Remaining Purse & Vacant Slots (Goa Auction)

After pre-auction retentions and blockbuster trades—including [Hardik Pandya moving to PBKS under Shreyas Iyer](/articles/ipl-2027-auction-final-list-locked-282-players-shortlisted-for-dec-16-goa-auction-hardik-pandya-under-shreyas-iyer-at-pbks)—the financial firepower across the 10 auction tables looks vastly different:

### Big-Budget Buyers (₹39+ Crore Purse)
- **Lucknow Super Giants (LSG):** **₹47.45 crore** remaining | **7 slots** left — The biggest wallet in Goa, giving LSG room to outbid rivals for a headline overseas pacer or Ben Stokes.
- **Kolkata Knight Riders (KKR):** **₹41.65 crore** remaining | **8 slots** left — Plenty of cash to rebuild bowling depth and explosive overseas firepower.
- **Sunrisers Hyderabad (SRH):** **₹40.15 crore** remaining | **7 slots** left — Strong flexibility to target death-overs specialists like Matheesha Pathirana or Anrich Nortje.
- **Delhi Capitals (DC):** **₹39.50 crore** remaining | **9 slots** left (**4 overseas**) — With 4 overseas openings and nearly ₹40 crore, DC will be active in almost every marquee set.

### Mid-Purse Tactical Franchises (₹27–31 Crore)
- **Mumbai Indians (MI):** **₹30.25 crore** remaining | **9 slots** left (**2 overseas**) — Plenty of slots to fill, making value buys and [uncapped Indian veterans like Ishant Sharma and Nitish Rana](/articles/ishant-sharma-nitish-rana-uncapped-players-ipl-2027-bcci-rule) key targets alongside a marquee pacer.
- **Chennai Super Kings (CSK):** **₹28.05 crore** remaining | **6 slots** left (**2 overseas**) — Expected to chase spin-all-rounders and familiar names like Pathirana or Rachin Ravindra.
- **Rajasthan Royals (RR):** **₹27.05 crore** remaining | **6 slots** left (**3 overseas**) — Strong scope to target top-order overseas power and pace.

### Tight-Budget Teams (Under ₹19 Crore)
- **Punjab Kings (PBKS):** **₹18.60 crore** remaining | **6 slots** left (**2 overseas**) — After [Marco Jansen\'s surprise IPL retirement at age 26](/articles/why-marco-jansen-retired-from-ipl-2027-at-age-26-after-rs7-cr-pbks-retention-ness-wadia-dale-steyn-r-ashwin-react), PBKS desperately need a pace-bowling all-rounder within a tighter budget.
- **Royal Challengers Bengaluru (RCB):** **₹14.15 crore** remaining | **5 slots** left (**1 overseas**) — With just one overseas spot left, RCB will likely put most of their focus on one impactful overseas signing plus domestic backups.
- **Gujarat Titans (GT):** **₹8.75 crore** remaining | **3 slots** left (**2 overseas**) — The tightest purse at the table, meaning GT must hunt smartly in lower base-price brackets rather than ₹2 crore bidding wars.

## 3 Bidding Wars That Will Define the Goa Auction

- **Indian Pace Scarcity (Deepak Chahar vs Avesh Khan):** Because only two Indian bowlers sit in the ₹2 crore pool, teams with ₹39+ crore purses like LSG, KKR, and DC are expected to drive prices up rapidly.
- **Death-Bowling Gold (Matheesha Pathirana & Trent Boult):** Franchises like CSK, MI, and SRH will battle hard for proven 4-over bankable quicks.
- **All-Rounder Hunt (Ben Stokes vs Wanindu Hasaranga vs Rachin Ravindra):** With PBKS, LSG, and KKR needing multi-skill balance, top all-rounders could easily cross the ₹10–15 crore mark.

Explore more pre-auction breakdowns and squad analyses on [CricApp News & Cricket Articles](https://www.cricapp.in/articles), or stay updated with [Live Match Scorecards](https://www.cricapp.in/live-scores).

## Frequently Asked Questions (FAQs)

### How many players are in the ₹2 crore base price bracket for IPL 2027?
- There are **25 players** in the highest ₹2 crore base price bracket for the IPL 2027 mini-auction, comprising **23 overseas players** and **2 Indian players** (Deepak Chahar and Avesh Khan).

### Which team has the highest remaining purse in the IPL 2027 auction?
- **Lucknow Super Giants (LSG)** enter the December 16 Goa auction with the highest remaining purse at **₹47.45 crore** to fill 7 slots, followed closely by KKR (₹41.65 crore) and SRH (₹40.15 crore).

### Which team has the lowest budget for the IPL 2027 mini-auction?
- **Gujarat Titans (GT)** have the smallest remaining purse at **₹8.75 crore** with 3 slots to fill, followed by Royal Challengers Bengaluru (₹14.15 crore).

### What time does the IPL 2027 auction start on December 16?
- The IPL 2027 auction starts early at **11:00 AM IST** on December 16, 2026, in Goa so it wraps up before India\'s 2nd ODI against Sri Lanka in Bengaluru.',
              'featured_image' => 'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80',
              'author_name' => 'Shubham Thakur',
              'tags' => 'IPL 2027 Auction, 2 Crore Players, Ben Stokes, Rachin Ravindra, Remaining Purse, Goa Auction',
              'status' => 'published',
              'is_featured' => true,
              'reading_time' => 6,
              'published_at' => Carbon::create(2026, 12, 8, 5, 0, 0, 'UTC'),
            ],
            [
              'title' => 'IPL 2027 Trade Window Deadline Today (Dec 9): Yashasvi Jaiswal Trade Buzz (KKR, MI, LSG), BCCI Rules & Goa Auction Impact',
              'slug' => 'ipl-2027-trade-window-deadline-dec-9-yashasvi-jaiswal-trade-buzz-kkr-mi-lsg',
              'category' => 'Tournament News',
              'excerpt' => 'The IPL 2027 player trading window closes today, December 9, 2026, with intense buzz around Yashasvi Jaiswal and interest from KKR, MI, and LSG. Check full BCCI trade rules, franchise purses, and what happens before the December 16 Goa auction on CricApp.',
              'content' => 'The **IPL 2027 player trading window officially closes today, December 9, 2026**, marking the final 24-hour deadline for franchises to swap players or execute all-cash deals before the **December 16 mini-auction in Goa**. After weeks of blockbuster retention moves and [high-profile trades like Hardik Pandya joining PBKS](/articles/ipl-2027-auction-final-list-locked-282-players-shortlisted-for-dec-16-goa-auction-hardik-pandya-under-shreyas-iyer-at-pbks), all eyes on deadline day have turned to India\'s explosive young opener **Yashasvi Jaiswal**.

Heavy last-minute speculation has linked **Kolkata Knight Riders (KKR)**, **Mumbai Indians (MI)**, and **Lucknow Super Giants (LSG)** to potential exploratory talks before the 5:00 PM IST cut-off. While Rajasthan Royals (RR) have built their top-order core around Jaiswal, deadline-day rumours have sent fans across [Live Cricket Scores & Match Updates](https://www.cricapp.in/live-scores) into a frenzy wondering whether one more mega-trade could reshape the Goa auction table.

## Why Is Yashasvi Jaiswal at the Centre of Deadline-Day Trade Buzz?

At just 24 years old, **Yashasvi Jaiswal** is one of the most valuable Indian all-format assets in the IPL. Capable of dismantling bowlers inside the powerplay while maintaining an aggressive scoring rate against both pace and spin, a left-handed Indian opener of his calibre rarely becomes available.

Three major franchises have been linked to pre-deadline interest for clear tactical reasons:

- **Lucknow Super Giants (LSG — ₹47.45 Crore Purse):** Entering the [IPL 2027 Goa auction with the biggest remaining purse](/articles/ipl-2027-auction-2-crore-marquee-players-all-10-teams-purse-slots), LSG have both the financial cushion to absorb an all-cash mega-deal and a clear appetite for an Indian superstar opener to headline their batting unit.
- **Kolkata Knight Riders (KKR — ₹41.65 Crore Purse):** With over ₹41 crore available and 8 slots to fill, KKR are actively hunting for explosive top-order firepower and an Indian match-winner who can dominate at Eden Gardens.
- **Mumbai Indians (MI — ₹30.25 Crore Purse):** Fresh off [Rohit Sharma returning as Mumbai Indians captain after the Hardik-Arshdeep trade](/articles/rohit-sharma-mumbai-indians-captain-ipl-2027-hardik-arshdeep-trade), MI always explore long-term Mumbai-bred Indian batting icons—and Jaiswal\'s domestic roots make him a natural fit if any door ever opens.

However, unless Rajasthan Royals receive an extraordinary player-plus-cash offer that strengthens multiple weak spots simultaneously, moving a generational Indian opener just seven days before the auction remains a massive gamble for RR.

## How the IPL Trading Window Rules Work on Deadline Day

Many fans wonder how deadline-day trades actually get approved by the BCCI before the auction gavel comes down. Under IPL trading regulations, a deal must pass four strict conditions:

- **Player Consent Is Mandatory:** Unlike some global sports leagues, no IPL franchise can force a trade. Both the player and both franchises must sign off before the BCCI approves the move.
- **All-Cash or Player-Swap Structure:** Teams can execute either a direct player-for-player swap (adjusting any salary difference against their remaining purse) or an all-cash buyout if the buying franchise has enough remaining budget.
- **Pre-Auction Freeze After December 9:** Once today\'s window shuts, squad lists are locked until the **December 16 Goa mini-auction** concludes. No further trades are permitted during the final week leading into the auction.
- **Post-Auction Window Reopens Later:** Under IPL rules, a second trading window normally opens after the auction until a month before the 2027 tournament begins—excluding players bought in the December 16 auction itself.

## How Deadline-Day Moves Could Impact the Dec 16 Goa Auction

Even a single late trade today directly shifts bidding dynamics for the **282 shortlisted players** competing for **66 open slots** in Goa:

- **Purse Balance Changes:** Any all-cash trade reduces the buying team\'s wallet immediately while adding extra crores to the selling franchise\'s purse for [the 25 marquee ₹2 crore base price stars](/articles/ipl-2027-auction-2-crore-marquee-players-all-10-teams-purse-slots) like Ben Stokes, Rachin Ravindra, Deepak Chahar, and Matheesha Pathirana.
- **Opening Slot Demand:** If KKR or LSG miss out on a trade today, expect aggressive bidding in Goa for top-order options and high-impact overseas openers such as Jake Fraser-McGurk and Rachin Ravindra.
- **India White-Ball Overlap:** With India\'s 2nd ODI against Sri Lanka taking place in Bengaluru on December 16, the BCCI has scheduled the Goa auction to start early at **11:00 AM IST**.

Stay tuned to [CricApp Cricket News & Articles](https://www.cricapp.in/articles) for confirmed deadline-day updates, team-by-team auction strategies, and live ball-by-ball coverage.

## Frequently Asked Questions (FAQs)

### When does the IPL 2027 player trading window close?
- The pre-auction **IPL 2027 trading window closes today, December 9, 2026**, exactly one week before the December 16 mini-auction in Goa.

### Has Yashasvi Jaiswal been traded from Rajasthan Royals?
- No official trade has been confirmed yet, though KKR, Mumbai Indians, and Lucknow Super Giants have all been linked to pre-deadline trade speculation.

### Can an IPL player reject a trade on deadline day?
- Yes, under BCCI IPL trading rules, a player\'s written consent is mandatory—a franchise cannot trade a player against their wishes.

### When is the IPL 2027 mini-auction taking place?
- The **IPL 2027 mini-auction** will take place on **December 16, 2026**, at the ITC Grand in Goa, starting at **11:00 AM IST**.',
              'featured_image' => 'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80',
              'author_name' => 'Shubham Thakur',
              'tags' => 'IPL 2027 Trade Window, Yashasvi Jaiswal, KKR, Mumbai Indians, LSG, Rajasthan Royals, Goa Auction',
              'status' => 'published',
              'is_featured' => true,
              'reading_time' => 6,
              'published_at' => Carbon::create(2026, 12, 9, 4, 30, 0, 'UTC'),
            ],
            [
              'title' => '7 Days to IPL 2027 Goa Auction (Dec 16): 5 Biggest Bidding Wars & Team Purse Power Rankings',
              'slug' => '7-days-to-ipl-2027-goa-auction-dec-16-5-biggest-bidding-wars-team-purse-power-rankings',
              'category' => 'Tournament News',
              'category_hi' => 'टूर्नामेंट व आईपीएल न्यूज़',
              'category_hinglish' => 'Tournament & IPL News',
              'excerpt' => 'With just one week left until the IPL 2027 mini-auction in Goa on December 16, 282 players are chasing 88 slots. Here is where the biggest bidding wars will erupt and which franchises hold the strongest purse advantage.',
              'content' => 'With the **IPL 2027 trade window wrapping up on December 9**, the countdown to the **December 16 mini-auction in Goa** has officially entered its final seven days. Across 10 franchises, **282 shortlisted players** are competing for **88 remaining squad slots**, setting up one of the fiercest tactical auctions in recent memory.

### 1. The Purse Power Equation Heading Into Goa
Unlike mega-auctions, mini-auctions reward teams with deep cash reserves targeting scarce skill sets—specifically **quality Indian fast bowlers, death-over specialists, and explosive pace-bowling all-rounders**.

- **High-Purse Spoilers (LSG — ₹47.45 Cr & KKR):** With massive financial cushion left, **Lucknow Super Giants** and **Kolkata Knight Riders** can easily outbid rivals for ₹2 crore marquee stars without breaking their squad balance.
- **Targeted Rebuilders (MI — ₹30.25 Cr | 9 Slots):** Mumbai Indians have nine gaps to plug, meaning smart value buys and [uncapped Indian options like Ishant Sharma and Nitish Rana](/articles/ishant-sharma-nitish-rana-uncapped-players-ipl-2027-bcci-rule) will be crucial alongside one marquee overseas strike bowler.
- **Tight-Budget Tacticians (PBKS — ₹18.60 Cr | 6 Slots):** After landing **Hardik Pandya** in an ₹18 crore trade under captain **Shreyas Iyer** and coach Ricky Ponting, Punjab Kings suffered a late jolt with **Marco Jansen\'s IPL retirement at age 26**—forcing PBKS to hunt smartly for a tall pace all-rounder within a tighter budget.

### 2. Five Areas Where ₹10+ Crore Bidding Wars Will Erupt
1. **Overseas Pace-Bowling All-Rounders:** Always the scarcest category in mini-auctions; teams like PBKS, MI, and LSG all need balance at No. 6–7.
2. **Express Death-Over Quicks:** Bowlers who consistently nail yorkers at 140+ kmph in overs 17–20 regularly cross the ₹12 crore mark in Goa-style mini-auctions.
3. **Indian Top-Order Powerplay Hitters:** Uncapped domestic stars coming off strong Syed Mushtaq Ali Trophy runs often trigger multi-team bidding wars.
4. **Wrist-Spinners Who Turn It Both Ways:** Middle-over wicket-takers remain worth their weight in gold on flat Indian decks.
5. **Experienced Indian Backups:** Veteran seamers and finishers entering the [282-player Goa shortlist](/articles/ipl-2027-auction-final-list-locked-282-players-shortlisted-for-dec-16-goa-auction-hardik-pandya-under-shreyas-iyer-at-pbks) at lower base prices give contenders cheap insurance.

### 3. What Happens Next Before December 16?
Expect franchise scouting rooms to finalize their Plan A and Plan B targets over the next five days. Follow live squad trackers, auction updates, and ball-by-ball match coverage anytime on [CricApp Live Scores](/live-scores).

### Frequently Asked Questions (FAQ)

**Q1: When and where is the IPL 2027 mini-auction taking place?**
The IPL 2027 mini-auction will be held in **Goa on December 16, 2026**.

**Q2: How many players are shortlisted for the IPL 2027 Goa Auction?**
A total of **282 players** are shortlisted to fill **88 available slots** across all 10 franchises.

**Q3: Which team has the biggest purse advantage before the Goa auction?**
Franchises like **Lucknow Super Giants (₹47.45 crore)** enter Goa with the strongest financial flexibility to dominate marquee bidding wars.',
              'featured_image' => '/uploads/articles/kl-rahul-sanju-samson-ind-vs-sl-1200x675.jpg',
              'author_name' => 'Shubham Thakur',
              'tags' => 'IPL 2027, IPL Auction Goa, Cricket News, Hardik Pandya, LSG Purse, CricApp',
              'status' => 'published',
              'is_featured' => true,
              'reading_time' => 5,
              'published_at' => Carbon::create(2026, 12, 9, 10, 45, 0, 'UTC'),
            ],
            [
              'title' => 'IPL 2027 Trade Window Closed? Complete Trade Summary, BCCI Rules & 6 Days to Goa Auction',
              'title_hi' => 'IPL 2027 ट्रेड विंडो बंद? अंतिम तिथि, ट्रेड नियमों और 16 दिसंबर गोवा ऑक्शन का पूरा अपडेट',
              'title_hinglish' => 'IPL 2027 Trade Window Closed? Final Date, Trade Rules & 16 Dec Goa Auction Update',
              'slug' => 'ipl-2027-trade-window-closed-complete-trade-summary-bcci-rules-goa-auction',
              'category' => 'Tournament News',
              'category_hi' => 'टूर्नामेंट व आईपीएल न्यूज़',
              'category_hinglish' => 'Tournament & IPL News',
              'excerpt' => 'Is the IPL 2027 trade window closed after the December 9 last date? Check the final trade status, BCCI freeze rules, Yashasvi Jaiswal & Hardik Pandya updates, and what happens next before the Dec 16 Goa auction.',
              'excerpt_hi' => 'क्या 9 दिसंबर की अंतिम तिथि के बाद IPL 2027 ट्रेड विंडो बंद हो गई है? जानिए BCCI के नियम, हार्दिक पांड्या ट्रेड, और 16 दिसंबर गोवा ऑक्शन से पहले का पूरा प्लान।',
              'excerpt_hinglish' => 'Kya 9 December ki last date ke baad IPL 2027 trade window close ho gayi hai? Jaaniye BCCI freeze rules, Hardik Pandya trade aur 16 Dec Goa auction ka poora breakdown.',
              'content' => 'With the **IPL 2027 trade window last date (December 9, 2026)** now behind us, fans across India are asking one big question: **is the IPL 2027 trade window closed**, and can franchises still swap players before the **December 16 mini-auction in Goa**?

### 1. Is the IPL 2027 Trade Window Closed?
Under BCCI IPL trading regulations, the pre-auction trading window **officially freezes one week before the auction** so that the **282-player shortlist** and each team\'s **remaining auction purse** stay locked for the bidding room. That means no new last-minute trades can be registered until after the [IPL 2027 Goa Auction on December 16](/articles/ipl-2027-auction-final-list-locked-282-players-shortlisted-for-dec-16-goa-auction-hardik-pandya-under-shreyas-iyer-at-pbks).

### 2. Biggest Confirmed Moves & Deadline-Day Buzz Recap
- **Confirmed Blockbuster — Hardik Pandya to PBKS & Arshdeep Singh to MI:** The headline move of the window remains **Hardik Pandya** joining **Punjab Kings** at an **₹18 crore** valuation under captain **Shreyas Iyer** and coach Ricky Ponting, while **Arshdeep Singh** moved to **Mumbai Indians**—covered in our [MI & PBKS IPL 2027 trade breakdown](/articles/rohit-sharma-mumbai-indians-captain-ipl-2027-hardik-arshdeep-trade).
- **Yashasvi Jaiswal Deadline Rumors:** Despite heavy deadline chatter linking **Yashasvi Jaiswal** with KKR, MI, and LSG—which we tracked in our [Dec 9 IPL 2027 trade window deadline report](/articles/ipl-2027-trade-window-deadline-dec-9-yashasvi-jaiswal-trade-buzz-kkr-mi-lsg)—marquee Indian openers rarely switch camps without mutual captaincy alignment.

### 3. What Happens in the Final 6 Days Before Goa (Dec 16)?
All 10 franchises now shift 100% of their focus to the **88 available auction slots** in Goa:
- **Purse Leaders:** Teams like **LSG (₹47.45 crore)** and **KKR** hold massive leverage in the [₹2 crore marquee player bracket](/articles/ipl-2027-auction-2-crore-marquee-players-all-10-teams-purse-slots).
- **Smart Value Targets:** With [uncapped Indian veterans like Ishant Sharma and Nitish Rana](/articles/ishant-sharma-nitish-rana-uncapped-players-ipl-2027-bcci-rule) in the pool and **Marco Jansen** retired, franchises will prioritize Indian death-bowling depth and pace all-rounders.
- Follow live match scores, domestic clashes, and daily IPL auction updates anytime on [CricApp Live Scores](/live-scores).

### Frequently Asked Questions (FAQ)

**Q1: What was the IPL 2027 trade window last date?**
The pre-auction IPL 2027 trade window closed on **December 9, 2026**, seven days before the Goa mini-auction.

**Q2: Can franchises trade players again after the IPL 2027 auction?**
Yes, under BCCI rules, a short post-auction trading window reopens briefly after the December 16 auction before locking for the season.

**Q3: When is the IPL 2027 mini-auction in Goa?**
The IPL 2027 mini-auction begins on **December 16, 2026**, in Goa.',
              'content_hi' => '**IPL 2027 ट्रेड विंडो की अंतिम तिथि (9 दिसंबर 2026)** बीत चुकी है और अब क्रिकेट फैंस के मन में सबसे बड़ा सवाल यही है कि **क्या IPL 2027 ट्रेड विंडो बंद हो गई है** और **16 दिसंबर गोवा ऑक्शन** से पहले क्या कोई और बदलाव हो सकता है?

### 1. क्या IPL 2027 ट्रेड विंडो बंद हो गई है?
BCCI के नियमों के अनुसार, मिनी-ऑक्शन से ठीक 7 दिन पहले प्री-ऑक्शन ट्रेड विंडो **फ्रीज़ (बंद)** हो जाती है ताकि सभी 10 फ्रेंचाइज़ी का बचा हुआ पर्स और **282 खिलाड़ियों की शॉर्टलिस्ट** तय रहे। अब [16 दिसंबर 2026 को गोवा ऑक्शन](/articles/ipl-2027-auction-final-list-locked-282-players-shortlisted-for-dec-16-goa-auction-hardik-pandya-under-shreyas-iyer-at-pbks) के बाद ही पोस्ट-ऑक्शन विंडो खुलेगी।

### 2. डेडलाइन तक के सबसे बड़े ट्रेड और चर्चा
- **हार्दिक पांड्या (PBKS) और अर्शदीप सिंह (MI):** इस विंडो का सबसे बड़ा कन्फर्म ट्रेड ₹18 करोड़ में हार्दिक पांड्या का पंजाब किंग्स जाना और अर्शदीप सिंह का मुंबई इंडियंस आना रहा, जिसकी पूरी जानकारी हमारे [MI-PBKS ट्रेड विश्लेषण](/articles/rohit-sharma-mumbai-indians-captain-ipl-2027-hardik-arshdeep-trade) में है।
- **यशस्वी जायसवाल ट्रेड बज़:** [9 दिसंबर ट्रेड डेडलाइन रिपोर्ट](/articles/ipl-2027-trade-window-deadline-dec-9-yashasvi-jaiswal-trade-buzz-kkr-mi-lsg) में KKR, MI और LSG से जुड़ी चर्चाएं रहीं, लेकिन बड़े भारतीय ओपनर्स का ट्रेड बिना आपसी सहमति के नहीं होता।

### 3. गोवा ऑक्शन से पहले आखिरी 6 दिन
अब सभी टीमें **88 खाली स्लॉट** भरने पर ध्यान देंगी। [सभी 10 टीमों का बचा हुआ पर्स और ₹2 करोड़ मार्की प्लेयर्स](/articles/ipl-2027-auction-2-crore-marquee-players-all-10-teams-purse-slots) और [अनकैप्ड भारतीय नियम](/articles/ishant-sharma-nitish-rana-uncapped-players-ipl-2027-bcci-rule) गोवा में बड़ी बोली तय करेंगे। लाइव स्कोर के लिए [CricApp लाइव स्कोर्स](/live-scores) देखें।',
              'content_hinglish' => '**IPL 2027 trade window ki last date (9 December 2026)** nikal chuki hai aur ab fans pooch rahe hain ki **kya IPL 2027 trade window close ho gayi hai** aur **16 December Goa Auction** se pehle kya hoga?

### 1. Kya IPL 2027 Trade Window Band Ho Gayi Hai?
BCCI ke rules ke mutabik, mini-auction se 7 din pehle pre-auction trade window **freeze** ho jaati hai taaki **282 players ki shortlist** aur har team ka remaining purse lock rahe. Ab seedha [16 December Goa Auction](/articles/ipl-2027-auction-final-list-locked-282-players-shortlisted-for-dec-16-goa-auction-hardik-pandya-under-shreyas-iyer-at-pbks) mein hi naye players kharide jayenge.

### 2. Confirmed Trades & Deadline Buzz Recap
- **Hardik Pandya to PBKS & Arshdeep Singh to MI:** Is window ka sabse bada confirmed swap ₹18 crore mein Hardik Pandya (PBKS) aur Arshdeep Singh (MI) ka raha — poori detail [MI & PBKS trade analysis](/articles/rohit-sharma-mumbai-indians-captain-ipl-2027-hardik-arshdeep-trade) mein padhein.
- **Yashasvi Jaiswal Buzz:** [9 Dec deadline report](/articles/ipl-2027-trade-window-deadline-dec-9-yashasvi-jaiswal-trade-buzz-kkr-mi-lsg) mein KKR, MI aur LSG ke rumors the, par marquee Indian openers bina player consent ke trade nahi hote.

### 3. Goa Auction (Dec 16) ke Aakhri 6 Din
Ab 10 teams **88 slots** ke liye ladengi — [all 10 teams purse & ₹2 crore marquee list](/articles/ipl-2027-auction-2-crore-marquee-players-all-10-teams-purse-slots) aur [uncapped Indian veterans](/articles/ishant-sharma-nitish-rana-uncapped-players-ipl-2027-bcci-rule) par sabki nazar rahegi. Live scores [CricApp Live Scores](/live-scores) par dekhein!',
              'featured_image' => 'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80',
              'author_name' => 'Shubham Thakur',
              'tags' => 'IPL 2027 Trade Window Closed, IPL Trade Window Last Date, IPL 2027 Goa Auction, Hardik Pandya, Yashasvi Jaiswal, CricApp',
              'status' => 'published',
              'is_featured' => true,
              'reading_time' => 5,
              'published_at' => Carbon::create(2026, 12, 10, 3, 45, 0, 'UTC'),
            ],
            [
              'title' => 'Shreyas Iyer Replaced by KL Rahul as ODI Vice-Captain, Sanju Samson Dropped from India T20I Squad vs Sri Lanka',
              'title_hi' => 'श्रेयस अय्यर से छीनी गई ODI उप-कप्तानी, KL राहुल बने उप-कप्तान और संजू सैमसन T20 टीम से बाहर!',
              'title_hinglish' => 'Shreyas Iyer se Chhini ODI Vice-Captaincy, KL Rahul Bane VC aur Sanju Samson T20 Squad se Bahar!',
              'slug' => 'shreyas-iyer-removed-odi-vice-captain-kl-rahul-sanju-samson-dropped-t20i-squad-ind-vs-sl',
              'category' => 'Tournament News',
              'category_hi' => 'टूर्नामेंट व आईपीएल न्यूज़',
              'category_hinglish' => 'Tournament & IPL News',
              'excerpt' => 'BCCI selectors made bold leadership and squad calls for IND vs SL 2026: KL Rahul replaces Shreyas Iyer as ODI vice-captain, while Sanju Samson misses out on the T20I squad as Vaibhav Sooryavanshi and Prabhsimran Singh earn spots.',
              'excerpt_hi' => 'भारत बनाम श्रीलंका सीरीज़ के लिए BCCI ने लिए बड़े फैसले: ODI में श्रेयस अय्यर की जगह KL राहुल उप-कप्तान बने, वहीं T20 टीम से संजू सैमसन बाहर और वैभव सूर्यवंशी व प्रभसिमरन सिंह को मौका मिला।',
              'excerpt_hinglish' => 'IND vs SL series ke liye BCCI ne liye bade faisle: ODI mein Shreyas Iyer ki jagah KL Rahul bane vice-captain, aur T20I squad se Sanju Samson bahar, Vaibhav Sooryavanshi & Prabhsimran Singh ko mila mauka.',
              'content' => 'The BCCI selection committee delivered major talking points in India\'s white-ball squad announcement for the **India vs Sri Lanka 2026 home series**, shaking up both the **ODI leadership group** and the **T20I batting core**.

### 1. KL Rahul Replaces Shreyas Iyer as ODI Vice-Captain
While **Shreyas Iyer** continues to lead India in the **T20I format** (with **Tilak Varma** as T20I vice-captain), selectors handed the **ODI vice-captaincy to KL Rahul**—moving Shreyas Iyer out of the 50-over leadership role after recent selection debates covered in our [IND vs SL 2026 squad selection breakdown](/articles/ind-vs-sl-2026-squad-selection-today-shubman-gill-captaincy-ishan-kishan-vs-shreyas-iyer-odi-spot-dec-13-series-schedule).

- **Why KL Rahul?** Selectors appear to favor Rahul\'s calm middle-order experience and wicketkeeping flexibility as the primary leadership deputy in 50-over cricket.
- **What It Means for Shreyas:** Iyer remains the **T20I captain** heading into the Sri Lanka series and also leads PBKS alongside Hardik Pandya ahead of the [IPL 2027 Goa Auction](/articles/ipl-2027-auction-final-list-locked-282-players-shortlisted-for-dec-16-goa-auction-hardik-pandya-under-shreyas-iyer-at-pbks).

### 2. Why Was Sanju Samson Dropped from the T20I Squad?
In the biggest surprise of the T20I list, **Sanju Samson** was left out despite his explosive pedigree. Instead, selectors backed aggressive young top-order talent:
- **Vaibhav Sooryavanshi:** Rewarded for fearless powerplay striking—read more about [Vaibhav Suryavanshi\'s meteoric rise](/articles/vaibhav-suryavanshi-how-a-15-year-old-from-bihar-rewrote-crickets-record-books).
- **Prabhsimran Singh:** Preferred as the wicketkeeper-batter option to pair with **Tilak Varma** (T20I VC) and **Shreyas Iyer** (T20I Captain).

### 3. Fan Debate & What Comes Next
Cricket fans are sharply divided on social media—many questioning why Samson was axed ahead of a home series while backing Rahul\'s ODI promotion. Follow the full **IND vs SL** series schedule, live ball-by-ball scorecards, and [IPL 2027 trade & auction updates](/articles/ipl-2027-trade-window-closed-complete-trade-summary-bcci-rules-goa-auction) on [CricApp Live Scores](/live-scores).

### Frequently Asked Questions (FAQ)

**Q1: Who replaced Shreyas Iyer as India\'s ODI vice-captain?**
**KL Rahul** replaced Shreyas Iyer as the vice-captain of India\'s ODI squad for the Sri Lanka series, while Iyer remains T20I captain.

**Q2: Who is India\'s T20I vice-captain against Sri Lanka?**
**Tilak Varma** is serving as the vice-captain of the Indian T20I squad under captain Shreyas Iyer.

**Q3: Why was Sanju Samson left out of the India T20I squad?**
Selectors opted for fresh young wicketkeeping and top-order options like **Prabhsimran Singh** and **Vaibhav Sooryavanshi** for the Sri Lanka T20Is.',
              'content_hi' => '**भारत बनाम श्रीलंका 2026** वाइट-बॉल सीरीज़ के लिए BCCI चयनकर्ताओं ने दो बड़े और चौंकाने वाले फैसले लिए हैं—एक तरफ ODI लीडरशिप में बदलाव हुआ है, तो दूसरी तरफ T20I टीम से एक बड़े स्टार की छुट्टी हो गई है।

### 1. श्रेयस अय्यर से छिनी ODI उप-कप्तानी, KL राहुल को मिली जिम्मेदारी
हालांकि **श्रेयस अय्यर** T20I टीम के **कप्तान** बने हुए हैं (जहाँ **तिलक वर्मा** उप-कप्तान हैं), लेकिन ODI सेटअप में चयनकर्ताओं ने **KL राहुल को नया उप-कप्तान** बनाया है। इससे पहले भी [IND vs SL 2026 स्क्वॉड सिलेक्शन](/articles/ind-vs-sl-2026-squad-selection-today-shubman-gill-captaincy-ishan-kishan-vs-shreyas-iyer-odi-spot-dec-13-series-schedule) को लेकर काफी चर्चा चल रही थी।

### 2. संजू सैमसन T20 टीम से बाहर क्यों हुए?
सबसे बड़ा झटका **संजू सैमसन** के फैंस को लगा, जिन्हें श्रीलंका के खिलाफ T20I स्क्वॉड से बाहर कर दिया गया है। उनकी जगह युवा और आक्रामक खिलाड़ियों को मौका मिला है:
- **वैभव सूर्यवंशी:** [15 साल की उम्र में रिकॉर्ड तोड़ने वाले वैभव सूर्यवंशी](/articles/vaibhav-suryavanshi-how-a-15-year-old-from-bihar-rewrote-crickets-record-books) पर चयनकर्ताओं ने बड़ा भरोसा जताया है।
- **प्रभसिमरन सिंह:** विकेटकीपर-बल्लेबाज के तौर पर प्रभसिमरन को संजू के ऊपर तरजीह दी गई।

### 3. आगे क्या होगा?
अब सभी की निगाहें [IPL 2027 गोवा ऑक्शन (16 दिसंबर)](/articles/ipl-2027-trade-window-closed-complete-trade-summary-bcci-rules-goa-auction) और भारत-श्रीलंका सीरीज़ पर हैं। लाइव स्कोर और हर अपडेट [CricApp लाइव स्कोर्स](/live-scores) पर देखें।',
              'content_hinglish' => '**IND vs SL 2026** white-ball series ke liye BCCI selectors ne 2 bade faisle liye hain—ODI leadership change aur T20I squad se bada drop!

### 1. KL Rahul Bane ODI Vice-Captain, Shreyas Iyer Hataaye Gaye
**Shreyas Iyer** abhi bhi **T20I Captain** hain (aur **Tilak Varma** T20I vice-captain hain), lekin ODI mein selectors ne **KL Rahul** ko naya vice-captain banaya hai. Poori squad detail aap hamare [IND vs SL 2026 squad selection article](/articles/ind-vs-sl-2026-squad-selection-today-shubman-gill-captaincy-ishan-kishan-vs-shreyas-iyer-odi-spot-dec-13-series-schedule) mein padh sakte hain.

### 2. Sanju Samson T20I Squad se Bahar Kyu Hue?
Sabse bada surprise yeh raha ki **Sanju Samson** ko T20I team se drop kar diya gaya hai. Selectors ne young aggressive options **Prabhsimran Singh** (wicketkeeper) aur [Vaibhav Suryavanshi](/articles/vaibhav-suryavanshi-how-a-15-year-old-from-bihar-rewrote-crickets-record-books) ko mauka diya hai.

Live scores aur [IPL 2027 Goa Auction updates](/articles/ipl-2027-trade-window-closed-complete-trade-summary-bcci-rules-goa-auction) dekhte rahein [CricApp Live Scores](/live-scores) par!',
              'featured_image' => '/uploads/articles/kl-rahul-sanju-samson-ind-vs-sl-1200x675.jpg',
              'author_name' => 'Shubham Thakur',
              'tags' => 'Shreyas Iyer, KL Rahul, Sanju Samson Dropped, India T20 Squad, Tilak Varma, Vaibhav Sooryavanshi, IND vs SL 2026, CricApp',
              'status' => 'published',
              'is_featured' => true,
              'reading_time' => 5,
              'published_at' => Carbon::create(2026, 12, 10, 4, 35, 0, 'UTC'),
            ],
        ];

        foreach ($articles as $data) {
            $data['user_id'] = $userId;
            $article = Article::firstOrCreate(
                ['slug' => $data['slug']],
                $data
            );
            if ($data['slug'] === 'shreyas-iyer-removed-odi-vice-captain-kl-rahul-sanju-samson-dropped-t20i-squad-ind-vs-sl'
                && $article->featured_image !== $data['featured_image']) {
                $article->update(['featured_image' => $data['featured_image']]);
            }
        }
    }
}
