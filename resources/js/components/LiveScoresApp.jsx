import React, { useState, useEffect, useMemo } from 'react';
import AdSlot from './AdSlot';
import CricketLoader from './CricketLoader';
import {
    Radio,
    Calendar,
    Trophy,
    Search,
    RefreshCw,
    MapPin,
    Clock,
    ChevronRight,
    X,
    Filter,
    Shield,
    Activity,
    Flame,
    Zap,
    ExternalLink,
    Globe,
    Archive,
    FolderArchive,
    AlertCircle,
    User,
    Sparkles,
    TrendingUp,
    Award,
    Star,
    Newspaper
} from 'lucide-react';

export default function LiveScoresApp({
    initialLive = [],
    initialScheduled = [],
    initialCompleted = [],
    cacheTtl = 15,
    initialTab = 'live',
    initialSection = 'international',
    needsFetch = false
}) {
    useEffect(() => {
        if (window.location.pathname !== '/') {
            document.title = 'CricApp - Real-Time Cricket Scores & Updates';
        }
    }, []);

    // Current primary section: 'international' or 'local'
    const [currentSection, setCurrentSection] = useState(() => {
        const urlParams = new URLSearchParams(window.location.search);
        const secParam = urlParams.get('section');
        if (['international', 'local'].includes(secParam)) return secParam;
        if (['international', 'local'].includes(initialSection)) return initialSection;
        try {
            const savedSec = localStorage.getItem('last_cricket_section');
            if (['international', 'local'].includes(savedSec)) return savedSec;
        } catch (e) {}
        return 'international';
    });

    const [activeTab, setActiveTab] = useState(() => {
        const urlParams = new URLSearchParams(window.location.search);
        const tabParam = urlParams.get('tab');
        if (['live', 'upcoming', 'recent', 'archives'].includes(tabParam)) return tabParam;
        if (initialTab && ['live', 'upcoming', 'recent', 'archives'].includes(initialTab)) return initialTab;
        return 'live';
    });

    // Helper: is match from local platform
    const isLocalMatch = (m) => Boolean(m && (m.is_local || String(m.id || '').startsWith('local_')));

    // Helper: check if completed match is from past 2 days (48 hours)
    const isPastTwoDays = (m) => {
        if (!m) return false;
        const dateVal = m.dateTimeGMT || m.match_date;
        if (!dateVal) return true; // fallback if no date
        const t = new Date(dateVal).getTime();
        if (isNaN(t)) return true;
        // Past 3 days (72 hours) or dismissed match -> show in Recent Results
        const diffHours = (Date.now() - t) / (3600 * 1000);
        return diffHours <= 72;
    };

    const isStaleExternalMatch = (m) => {
        if (!m || isLocalMatch(m)) return false;
        const rawDate = m.dateTimeGMT;
        if (!rawDate) return false;
        const normDate = /(?:Z|[+-]\d{2}:?\d{2})$/i.test(String(rawDate).trim()) ? String(rawDate).trim() : `${String(rawDate).trim()}Z`;
        const ts = new Date(normDate).getTime();
        if (isNaN(ts)) return false;
        const ageHours = (Date.now() - ts) / (3600 * 1000);
        const hay = `${m.matchType || ''} ${m.name || ''} ${m.series || ''}`.toLowerCase();
        const isMultiDay = /test|first class|four-day|4-day|3-day|ranji|sheffield|plunket|county/.test(hay);
        return ageHours > (isMultiDay ? 144 : 48);
    };

    const isMatchEnded = (m) => {
        if (!m) return false;
        const st = (m.status_text || '').toLowerCase();
        // Local platform matches: status is set by umpire / admin or auto-dismissal
        if (isLocalMatch(m)) {
            return m.status === 'completed' || m.status === 'abandoned' || Boolean(m.is_dismissed) || st.includes('dismiss');
        }

        // Stale ghost matches from CricAPI (older than 48h ODI/T20 or 6d Test) never belong in Live Matches
        if (isStaleExternalMatch(m)) {
            return true;
        }

        // 1. Any match with explicit completed text (won by, beat, tied, drawn, etc.) is ALWAYS ENDED!
        const isCompletedText = ['won by', 'won the match', 'won the series', ' beat ', 'tied', 'drawn', 'conceded', 'match ended', 'abandon', 'cancel', 'no result'].some(w => st.includes(w));
        if (isCompletedText) {
            return true;
        }

        // 2. INNINGS BREAK / BREAK / LUNCH / TEA / DINNER: ALWAYS LIVE, NEVER ENDED!
        const isInningsBreak = ['innings break', 'inn break', 'break', 'lunch', 'tea', 'dinner', 'strategic timeout', 'drinks'].some(w => st.includes(w));
        if (isInningsBreak) {
            return false;
        }

        // 3. Chasing matches are ALWAYS LIVE, NEVER ended!
        const isChasing = ['need ', 'require ', 'target '].some(w => st.includes(w));
        if (isChasing) return false;

        // 4. Real toss is LIVE/upcoming, not ended
        const isToss = ['opt to', 'elected to', 'chose to'].some(w => st.includes(w)) || (st.includes('toss') && !st.includes('abandon'));
        if (isToss) return false;

        // 5. Ongoing Test match (Stumps, trail by, lead by, Day 1-4) is NOT ended!
        if ((st.includes('stump') || st.includes('trail') || st.includes('lead') || /day\s*[1-4]/.test(st)) &&
            !['won by', 'won the match', ' beat ', 'drawn', 'tied', 'abandon'].some(w => st.includes(w))) {
            return false;
        }

        // 6. In-Progress, Rain, Weather Delays
        const isInProgress = st.includes('in progress') || st.includes('rain') || st.includes('delay');
        if (isInProgress) return false;

        if (m.status === 'completed' || m.status === 'abandoned' || m.matchEnded) {
            return true;
        }

        // Scheduled matches with no scores are definitely UPCOMING, never ended!
        if (m.status === 'scheduled' && (!m.score || !Array.isArray(m.score) || m.score.length === 0)) {
            return false;
        }

        if (Array.isArray(m.score) && m.score.length >= 2) {
            const isTest = (m.matchType || '').toLowerCase().includes('test') || /day\s*[1-4]/.test(st);
            if (!isTest) {
                const o2 = parseFloat(m.score[1].overs || m.score[1].o || 0);
                if (o2 >= 50 || (o2 >= 20 && (m.matchType || '').toLowerCase().includes('t20'))) return true;
            }
        }
        return false;
    };

    // Filter scheduled matches: move genuinely live matches to live, and completed matches to completed
    const wronglyScheduledLive = (initialScheduled || []).filter(m => m.score && Array.isArray(m.score) && m.score.length > 0 && !isMatchEnded(m));
    const wronglyScheduledCompleted = (initialScheduled || []).filter(m => isMatchEnded(m));
    const cleanScheduledInit = (initialScheduled || []).filter(m => !isMatchEnded(m) && !(m.score && Array.isArray(m.score) && m.score.length > 0));

    // Also sanitize initialLive: if any match in initialLive is already completed, move to completed
    const completedFromLive = (initialLive || []).filter(m => isMatchEnded(m));
    const cleanLiveInit = (initialLive || []).filter(m => !isMatchEnded(m));

    const sanitizedInitLive = [...cleanLiveInit, ...wronglyScheduledLive.map(m => ({ ...m, status: 'live' }))];
    const sanitizedInitCompleted = [...(initialCompleted || []), ...wronglyScheduledCompleted.map(m => ({ ...m, status: 'completed' })), ...completedFromLive.map(m => ({ ...m, status: 'completed' }))];

    const [liveMatches, setLiveMatches] = useState(sanitizedInitLive);
    const [scheduledMatches, setScheduledMatches] = useState(cleanScheduledInit);
    const [completedMatches, setCompletedMatches] = useState(sanitizedInitCompleted);

    const [searchQuery, setSearchQuery] = useState('');
    const [selectedFormat, setSelectedFormat] = useState('all');
    const [selectedSeries, setSelectedSeries] = useState(() => {
        const urlParams = new URLSearchParams(window.location.search);
        return urlParams.get('series') || 'all';
    });
    const [isFetchingSeries, setIsFetchingSeries] = useState(false);
    const [autoRefresh, setAutoRefresh] = useState(true);
    const [isRefreshing, setIsRefreshing] = useState(false);
    const [refreshSuccessToast, setRefreshSuccessToast] = useState(false);
    const [lastUpdated, setLastUpdated] = useState(new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }));

    // Modal state for quick scorecard
    const [modalMatch, setModalMatch] = useState(null);
    const [scorecardData, setScorecardData] = useState(null);
    const [loadingScorecard, setLoadingScorecard] = useState(false);

    // Points Table Modal state
    const [pointsTableModal, setPointsTableModal] = useState(null); // { seriesName, match }
    const [fetchedPointsTable, setFetchedPointsTable] = useState(null);
    const [loadingPointsTable, setLoadingPointsTable] = useState(false);
    const [selectedGroupTab, setSelectedGroupTab] = useState(0);

    // Series Schedule & Upcoming Matches Modal state
    const [scheduleModal, setScheduleModal] = useState(null); // { seriesName, match }
    const [fetchedSchedule, setFetchedSchedule] = useState(null);
    const [loadingSchedule, setLoadingSchedule] = useState(false);
    const [scheduleTab, setScheduleTab] = useState('upcoming'); // 'upcoming' | 'live' | 'completed' | 'all'

    // Player Search & Career Profile Modal state
    const [playerResults, setPlayerResults] = useState([]);
    const [isSearchingPlayers, setIsSearchingPlayers] = useState(false);
    const [selectedPlayer, setSelectedPlayer] = useState(null);
    const [playerProfileData, setPlayerProfileData] = useState(null);
    const [loadingPlayerProfile, setLoadingPlayerProfile] = useState(false);

    // Sync browser Back/Forward navigation with section and tab
    useEffect(() => {
        const handlePopState = () => {
            const urlParams = new URLSearchParams(window.location.search);
            const secParam = urlParams.get('section');
            if (['international', 'local'].includes(secParam)) {
                setCurrentSection(secParam);
            }
            const tabParam = urlParams.get('tab');
            if (['live', 'upcoming', 'recent', 'archives'].includes(tabParam)) {
                setActiveTab(tabParam);
            }
            const seriesParam = urlParams.get('series');
            setSelectedSeries(seriesParam || 'all');
        };
        window.addEventListener('popstate', handlePopState);
        return () => window.removeEventListener('popstate', handlePopState);
    }, []);

    // Sync section change
    const handleSectionChange = (section) => {
        setCurrentSection(section);
        handleSeriesSelect('all');
        try {
            localStorage.setItem('last_cricket_section', section);
        } catch (e) {}
        const url = new URL(window.location);
        url.searchParams.set('section', section);
        window.history.pushState({}, '', url);
    };

    // Sync tab to URL (always defaults back to 'live' on fresh visit)
    const handleTabChange = (tab) => {
        setActiveTab(tab);
        handleSeriesSelect('all');
        const url = new URL(window.location);
        url.searchParams.set('tab', tab);
        window.history.pushState({}, '', url);
    };

    // Manual or Auto-fetch data from API
    const fetchLatestData = async (forceRefresh = false) => {
        setIsRefreshing(true);
        try {
            const url = `/api/matches/summary${forceRefresh ? '?refresh=true' : ''}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('Failed to fetch matches');
            const data = await res.json();

            let liveList = data.live || [];
            let scheduledList = data.scheduled || [];
            let completedList = data.completed || [];

            // Move any wrongly placed matches to their correct categories
            const completedFromLive = liveList.filter(m => isMatchEnded(m));
            const completedFromScheduled = scheduledList.filter(m => isMatchEnded(m));
            const liveFromScheduled = scheduledList.filter(m => m.score && Array.isArray(m.score) && m.score.length > 0 && !isMatchEnded(m));

            const cleanLive = liveList.filter(m => !isMatchEnded(m));
            const cleanScheduled = scheduledList.filter(m => !isMatchEnded(m) && !(m.score && Array.isArray(m.score) && m.score.length > 0));

            const finalLive = [...cleanLive, ...liveFromScheduled.map(m => ({ ...m, status: 'live' }))];
            const finalCompleted = [
                ...completedList,
                ...completedFromLive.map(m => ({ ...m, status: 'completed' })),
                ...completedFromScheduled.map(m => ({ ...m, status: 'completed' }))
            ];
            const seenComp = new Set();
            const dedupedCompleted = finalCompleted.filter(m => {
                if (!m || !m.id || seenComp.has(m.id)) return false;
                seenComp.add(m.id);
                return true;
            });

            setLiveMatches(finalLive);
            setScheduledMatches(cleanScheduled);
            setCompletedMatches(dedupedCompleted);
            setLastUpdated(new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }));
            if (forceRefresh) {
                setRefreshSuccessToast(true);
                setTimeout(() => setRefreshSuccessToast(false), 2500);
            }
        } catch (err) {
            console.error('Error fetching live matches:', err);
        } finally {
            setIsRefreshing(false);
        }
    };

    // Auto-refresh interval: pause when tab is hidden, slow down when no live matches are active
    useEffect(() => {
        if (!autoRefresh) return;
        const pollMs = liveMatches.length > 0 ? 30000 : 120000;
        let lastFetchedAt = Date.now();
        const interval = setInterval(() => {
            if (typeof document !== 'undefined' && document.hidden) return;
            lastFetchedAt = Date.now();
            fetchLatestData(false);
        }, pollMs);

        const handleVisibility = () => {
            if (typeof document !== 'undefined' && !document.hidden && (Date.now() - lastFetchedAt > 25000)) {
                lastFetchedAt = Date.now();
                fetchLatestData(false);
            }
        };
        document.addEventListener('visibilitychange', handleVisibility);
        return () => {
            clearInterval(interval);
            document.removeEventListener('visibilitychange', handleVisibility);
        };
    }, [autoRefresh, liveMatches.length]);

    // Select series with instant UI update, URL sync, and API fetch
    const handleSeriesSelect = (seriesName) => {
        const target = (!seriesName || seriesName === 'all') ? 'all' : seriesName;
        setSelectedSeries(target);

        // Update URL
        try {
            const url = new URL(window.location);
            if (target !== 'all') {
                url.searchParams.set('series', target);
            } else {
                url.searchParams.delete('series');
            }
            window.history.pushState({}, '', url);
        } catch (e) {}

        // Trigger API fetch for the selected series
        if (target !== 'all') {
            setIsFetchingSeries(true);
            fetch(`/api/series-schedule?series_name=${encodeURIComponent(target)}`)
                .then(res => res.json())
                .then(data => {
                    if (data && data.status === 'success' && Array.isArray(data.matches) && data.matches.length > 0) {
                        setScheduledMatches(prev => {
                            const map = new Map(prev.map(m => [String(m.id), m]));
                            (data.upcoming || data.matches.filter(m => m.status === 'scheduled')).forEach(m => {
                                if (!map.has(String(m.id))) {
                                    map.set(String(m.id), m);
                                }
                            });
                            return Array.from(map.values());
                        });
                        setLiveMatches(prev => {
                            const map = new Map(prev.map(m => [String(m.id), m]));
                            (data.live || data.matches.filter(m => m.status === 'live')).forEach(m => {
                                if (!map.has(String(m.id))) {
                                    map.set(String(m.id), m);
                                }
                            });
                            return Array.from(map.values());
                        });
                        setCompletedMatches(prev => {
                            const map = new Map(prev.map(m => [String(m.id), m]));
                            (data.completed || data.matches.filter(m => m.status === 'completed')).forEach(m => {
                                if (!map.has(String(m.id))) {
                                    map.set(String(m.id), m);
                                }
                            });
                            return Array.from(map.values());
                        });
                    }
                })
                .catch(err => {
                    console.error('Error fetching series schedule API:', err);
                })
                .finally(() => {
                    setIsFetchingSeries(false);
                });
        }
    };

    // Auto-fetch series schedule on mount if pre-selected in URL, or fetch matches immediately on cold SSR cache
    useEffect(() => {
        const urlParams = new URLSearchParams(window.location.search);
        const s = urlParams.get('series');
        if (s && s !== 'all') {
            handleSeriesSelect(s);
        }
        if (needsFetch) {
            fetchLatestData(false);
        }
    }, []);

    // Open scorecard modal and load data
    const openScorecardModal = async (match) => {
        setModalMatch(match);
        setScorecardData(null);
        setLoadingScorecard(true);
        try {
            const res = await fetch(`/api/matches/${match.id}/scorecard`, { headers: { 'Accept': 'application/json' } });
            if (res.ok) {
                const data = await res.json();
                setScorecardData(data);
            }
        } catch (err) {
            console.error('Error loading scorecard:', err);
        } finally {
            setLoadingScorecard(false);
        }
    };

    // Live Player Search Debounce
    useEffect(() => {
        const q = searchQuery.trim();
        if (q.length < 2) {
            setPlayerResults([]);
            return;
        }

        const timer = setTimeout(async () => {
            try {
                setIsSearchingPlayers(true);
                const res = await fetch(`/api/players/lookup?query=${encodeURIComponent(q)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data.status === 'success' && Array.isArray(data.players)) {
                        setPlayerResults(data.players);
                    } else {
                        setPlayerResults([]);
                    }
                }
            } catch (err) {
                console.error('Player search error:', err);
            } finally {
                setIsSearchingPlayers(false);
            }
        }, 220);

        return () => clearTimeout(timer);
    }, [searchQuery]);

    // Open player career profile modal
    const handleOpenPlayerProfile = async (player) => {
        setSelectedPlayer(player);
        setPlayerProfileData(null);
        setLoadingPlayerProfile(true);
        try {
            const pId = player.id || player.user_id;
            const res = await fetch(`/api/player/${pId}?name=${encodeURIComponent(player.name)}`, {
                headers: { 'Accept': 'application/json' }
            });
            if (res.ok) {
                const json = await res.json();
                if (json.status === 'success' && json.data) {
                    setPlayerProfileData(json.data);
                }
            }
        } catch (err) {
            console.error('Error fetching player profile:', err);
        } finally {
            setLoadingPlayerProfile(false);
        }
    };

    // Helper to find matches for a given player or country
    const getMatchesForPlayer = (player) => {
        if (!player) return [];
        const pCountry = (player.country || '').toLowerCase().trim();
        const pName = (player.name || '').toLowerCase().trim();
        const allPool = [...liveMatches, ...scheduledMatches, ...completedMatches];
        return allPool.filter(m => {
            const nameStr = (m.name || '').toLowerCase();
            const seriesStr = (m.series || m.series_name || '').toLowerCase();
            const teamsArr = Array.isArray(m.teams) ? m.teams.map(t => (t || '').toLowerCase()) : [];
            if (pName && (nameStr.includes(pName) || seriesStr.includes(pName))) return true;
            if (pCountry && pCountry !== 'local club' && pCountry !== 'grassroots cricket') {
                if (nameStr.includes(pCountry) || seriesStr.includes(pCountry) || teamsArr.includes(pCountry)) return true;
            }
            return false;
        });
    };

    // Filter by Section (International vs Local)
    const sectionLive = useMemo(() => {
        return liveMatches.filter(m => currentSection === 'local' ? isLocalMatch(m) : !isLocalMatch(m));
    }, [liveMatches, currentSection]);

    const sectionScheduled = useMemo(() => {
        return scheduledMatches.filter(m => currentSection === 'local' ? isLocalMatch(m) : !isLocalMatch(m));
    }, [scheduledMatches, currentSection]);

    // Section completed split into Recent (past 2 days) and Archives (older / dismissed)
    const { sectionRecent, sectionArchives } = useMemo(() => {
        const pool = completedMatches.filter(m => currentSection === 'local' ? isLocalMatch(m) : !isLocalMatch(m));
        const recent = [];
        const archives = [];
        pool.forEach(m => {
            if (isPastTwoDays(m)) {
                recent.push(m);
            } else {
                archives.push(m);
            }
        });
        return { sectionRecent: recent, sectionArchives: archives };
    }, [completedMatches, currentSection]);

    // Overall Section Counts for the top switcher
    const internationalCounts = useMemo(() => {
        const l = liveMatches.filter(m => !isLocalMatch(m)).length;
        const u = scheduledMatches.filter(m => !isLocalMatch(m)).length;
        const c = completedMatches.filter(m => !isLocalMatch(m));
        const r = c.filter(m => isPastTwoDays(m)).length;
        const a = c.filter(m => !isPastTwoDays(m)).length;
        return { live: l, upcoming: u, recent: r, archives: a, total: l + u + r + a };
    }, [liveMatches, scheduledMatches, completedMatches]);

    const localCounts = useMemo(() => {
        const l = liveMatches.filter(m => isLocalMatch(m)).length;
        const u = scheduledMatches.filter(m => isLocalMatch(m)).length;
        const c = completedMatches.filter(m => isLocalMatch(m));
        const r = c.filter(m => isPastTwoDays(m)).length;
        const a = c.filter(m => !isPastTwoDays(m)).length;
        return { live: l, upcoming: u, recent: r, archives: a, total: l + u + r + a };
    }, [liveMatches, scheduledMatches, completedMatches]);

    // Current list based on active tab
    const currentList = useMemo(() => {
        if (activeTab === 'live') return sectionLive;
        if (activeTab === 'upcoming') return sectionScheduled;
        if (activeTab === 'archives') return sectionArchives;
        return sectionRecent;
    }, [activeTab, sectionLive, sectionScheduled, sectionRecent, sectionArchives]);

    // Unique series for the active tab sorted with International series first, then Leagues, then Domestic
    const seriesStats = useMemo(() => {
        const map = {};
        currentList.forEach(match => {
            const s = resolveSeriesName(match);
            const p = getMatchPriority(match);
            if (!map[s]) {
                map[s] = { count: 0, minPriority: p };
            }
            map[s].count += 1;
            if (p < map[s].minPriority) {
                map[s].minPriority = p;
            }
        });
        return Object.entries(map)
            .map(([name, info]) => ({ name, count: info.count, minPriority: info.minPriority }))
            .sort((a, b) => (a.minPriority - b.minPriority) || (b.count - a.count));
    }, [currentList]);

    // Filter matches by search query, format, and selected series (supports player search e.g. Rohit -> India match)
    const filteredMatches = useMemo(() => {
        const q = searchQuery.toLowerCase().trim();

        // Player to team mapping dictionary
        const playerTeamMap = {
            'rohit': 'india', 'sharma': 'india', 'hitman': 'india',
            'virat': 'india', 'kohli': 'india', 'cheeku': 'india',
            'bumrah': 'india', 'jassi': 'india',
            'dhoni': 'india', 'msd': 'india', 'thala': 'india',
            'gill': 'india', 'shubman': 'india',
            'pant': 'india', 'rishabh': 'india',
            'hardik': 'india', 'pandya': 'india',
            'jadeja': 'india', 'jaddu': 'india',
            'shami': 'india', 'siraj': 'india',
            'kl rahul': 'india', 'rahul': 'india',
            'surya': 'india', 'sky': 'india', 'suryakumar': 'india',
            'jaiswal': 'india', 'ashwin': 'india', 'kuldeep': 'india',
            'axar': 'india', 'arshdeep': 'india', 'samson': 'india', 'ishan': 'india',
            'babar': 'pakistan', 'rizwan': 'pakistan', 'shaheen': 'pakistan', 'naseem': 'pakistan',
            'cummins': 'australia', 'head': 'australia', 'starc': 'australia', 'smith': 'australia', 'warner': 'australia', 'maxwell': 'australia',
            'root': 'england', 'stokes': 'england', 'buttler': 'england', 'brook': 'england',
            'williamson': 'new zealand', 'boult': 'new zealand', 'ravindra': 'new zealand',
            'rashid': 'afghanistan', 'gurbaz': 'afghanistan',
            'rabada': 'south africa', 'klaasen': 'south africa', 'de kock': 'south africa',
        };

        const playerCountries = playerResults.map(p => (p.country || '').toLowerCase().trim()).filter(c => c && c !== 'local club' && c !== 'grassroots cricket');
        const mappedTeam = q ? (playerTeamMap[q] || (playerCountries.length > 0 ? playerCountries[0] : null)) : null;

        return currentList.filter(match => {
            const resolvedSeries = resolveSeriesName(match);

            // 1. Search Query Filter (if active)
            if (q) {
                const nameMatch = (match.name || '').toLowerCase().includes(q);
                const venueMatch = (match.venue || '').toLowerCase().includes(q);
                const seriesMatch = (match.series || match.series_name || '').toLowerCase().includes(q) || resolvedSeries.toLowerCase().includes(q);
                const statusMatch = (match.status_text || '').toLowerCase().includes(q);
                const teamsMatch = Array.isArray(match.teams)
                    ? match.teams.some(t => (t || '').toLowerCase().includes(q))
                    : false;
                const playersMatch = Array.isArray(match.players)
                    ? match.players.some(p => (p || '').toLowerCase().includes(q))
                    : false;
                const batsmenMatch = Array.isArray(match.current_batsmen)
                    ? match.current_batsmen.some(b => (b?.name || '').toLowerCase().includes(q))
                    : false;

                // Match if this player's national team is in this match
                const teamPlayerMatch = mappedTeam && (
                    (match.name || '').toLowerCase().includes(mappedTeam) ||
                    (match.series || match.series_name || '').toLowerCase().includes(mappedTeam) ||
                    resolvedSeries.toLowerCase().includes(mappedTeam) ||
                    (Array.isArray(match.teams) && match.teams.some(t => (t || '').toLowerCase().includes(mappedTeam)))
                );

                const matchesSearch = nameMatch || venueMatch || seriesMatch || statusMatch || teamsMatch || playersMatch || batsmenMatch || teamPlayerMatch;
                if (!matchesSearch) return false;
            }

            // 2. Format Filter
            if (selectedFormat !== 'all') {
                const formatStr = (match.matchType || '').toLowerCase();
                if (!formatStr.includes(selectedFormat.toLowerCase())) return false;
            }

            // 3. Series Filter
            if (selectedSeries !== 'all') {
                const matchSeries = resolvedSeries.trim().toLowerCase();
                const targetSeries = selectedSeries.trim().toLowerCase();
                if (matchSeries !== targetSeries) return false;
            }

            return true;
        }).sort((a, b) => {
            const pa = getMatchPriority(a);
            const pb = getMatchPriority(b);
            if (pa !== pb) return pa - pb;
            const ta = Date.parse(a?.dateTimeGMT || '') || 0;
            const tb = Date.parse(b?.dateTimeGMT || '') || 0;
            return tb - ta;
        });
    }, [currentList, searchQuery, selectedFormat, selectedSeries, playerResults]);

    // Group filtered matches by series with International groups strictly first, Domestic last
    const matchesGroupedBySeries = useMemo(() => {
        const groups = {};
        filteredMatches.forEach(match => {
            const series = resolveSeriesName(match);
            if (!groups[series]) {
                groups[series] = [];
            }
            groups[series].push(match);
        });
        return Object.entries(groups)
            .map(([seriesName, matches]) => ({
                seriesName,
                matches,
                minPriority: Math.min(...matches.map(getMatchPriority)),
                newestTs: Math.max(...matches.map(m => Date.parse(m?.dateTimeGMT || '') || 0)),
            }))
            .sort((a, b) => (a.minPriority - b.minPriority) || (b.newestTs - a.newestTs))
            .map(({ seriesName, matches }) => ({ seriesName, matches }));
    }, [filteredMatches]);

    // All known matches across all tabs (for global series standings)
    const allKnownMatches = useMemo(() => {
        return [...liveMatches, ...scheduledMatches, ...completedMatches];
    }, [liveMatches, scheduledMatches, completedMatches]);

    // Dynamic Points Table calculation for selected series
    const activePointsTable = useMemo(() => {
        if (!pointsTableModal?.seriesName) return null;
        return computeSeriesPointsTable(pointsTableModal.seriesName, allKnownMatches);
    }, [pointsTableModal, allKnownMatches]);

    const openPointsTableModal = (seriesName, match) => {
        const resolved = (match ? resolveSeriesName(match) : null) || seriesName;
        setPointsTableModal({ seriesName: resolved, match });
        setSelectedGroupTab(0);
        setFetchedPointsTable(null);
        setLoadingPointsTable(true);

        const mName = (match?.name || seriesName || '').toLowerCase();
        const mDesc = (match?.match_desc || match?.matchType || '').toLowerCase();

        const sId = match?.series_id || '';
        fetch(`/api/points-table?series_name=${encodeURIComponent(resolved || '')}&series_id=${encodeURIComponent(sId)}`)
            .then(res => res.json())
            .then(data => {
                if (data && data.groups && data.groups.length > 0) {
                    setFetchedPointsTable(data);
                    const groupIdx = data.groups.findIndex(g => {
                        const gName = (g.groupName || '').toLowerCase();
                        if (mDesc && (gName.includes(mDesc) || mDesc.includes(gName))) return true;
                        if (g.teams && Array.isArray(g.teams) && g.teams.some(t => {
                            const tName = (t.team || t.name || '').toLowerCase();
                            const tCode = (t.code || '').toLowerCase();
                            return (tName && mName.includes(tName)) || (tCode && mName.includes(tCode));
                        })) return true;
                        return mName.includes(gName);
                    });
                    if (groupIdx !== -1) {
                        setSelectedGroupTab(groupIdx);
                    }
                }
            })
            .catch(() => {})
            .finally(() => {
                setLoadingPointsTable(false);
            });
    };

    const openScheduleModal = (seriesName, match) => {
        const resolved = (match ? resolveSeriesName(match) : null) || seriesName;
        setScheduleModal({ seriesName: resolved, match });
        setScheduleTab('upcoming');
        setFetchedSchedule(null);
        setLoadingSchedule(true);

        const sId = match?.series_id || '';
        fetch(`/api/series-schedule?series_name=${encodeURIComponent(resolved || '')}&series_id=${encodeURIComponent(sId)}`)
            .then(res => res.json())
            .then(data => {
                if (data && data.status === 'success' && data.matches && data.matches.length > 0) {
                    setFetchedSchedule(data);
                    if (data.upcoming && data.upcoming.length > 0) {
                        setScheduleTab('upcoming');
                    } else if (data.live && data.live.length > 0) {
                        setScheduleTab('live');
                    } else {
                        setScheduleTab('all');
                    }
                }
            })
            .catch(() => {})
            .finally(() => {
                setLoadingSchedule(false);
            });
    };

    // Derived active schedule fixtures (API data with seamless fallback to allKnownMatches)
    const activeScheduleMatches = useMemo(() => {
        if (!scheduleModal?.seriesName) return { all: [], upcoming: [], live: [], completed: [] };
        if (fetchedSchedule?.matches && fetchedSchedule.matches.length > 0) {
            return {
                all: fetchedSchedule.matches,
                upcoming: fetchedSchedule.upcoming || fetchedSchedule.matches.filter(m => m.status === 'scheduled'),
                live: fetchedSchedule.live || fetchedSchedule.matches.filter(m => m.status === 'live'),
                completed: fetchedSchedule.completed || fetchedSchedule.matches.filter(m => m.status === 'completed'),
            };
        }
        // Fallback to allKnownMatches
        const target = scheduleModal.seriesName.toLowerCase();
        const targetId = scheduleModal.match?.series_id ? String(scheduleModal.match.series_id) : null;
        const matched = allKnownMatches.filter(m => {
            const sName = resolveSeriesName(m).toLowerCase();
            const sId = m.series_id ? String(m.series_id) : null;
            return (targetId && sId === targetId) || sName === target || sName.includes(target) || target.includes(sName);
        });
        return {
            all: matched,
            upcoming: matched.filter(m => m.status === 'scheduled'),
            live: matched.filter(m => m.status === 'live'),
            completed: matched.filter(m => m.status === 'completed'),
        };
    }, [scheduleModal, fetchedSchedule, allKnownMatches]);

    return (
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6 relative">
            {/* Top Glowing Refresh Progress Bar */}
            {isRefreshing && (
                <div className="fixed top-0 left-0 right-0 h-1 z-50 bg-gradient-to-r from-amber-400 via-indigo-500 to-rose-500 animate-pulse shadow-lg shadow-indigo-500/50 pointer-events-none" />
            )}

            {/* Floating Refresh Status Indicator Pill */}
            {isRefreshing && (
                <div className="fixed top-20 left-1/2 -translate-x-1/2 z-50 flex items-center gap-2.5 px-4 py-2 bg-slate-900/95 dark:bg-slate-900/95 text-white text-xs font-bold rounded-full shadow-2xl border border-indigo-500/40 backdrop-blur-md animate-bounce">
                    <RefreshCw className="w-3.5 h-3.5 text-amber-400 animate-spin" />
                    <span>Updating live match scores...</span>
                </div>
            )}

            {/* Success Toast */}
            {refreshSuccessToast && !isRefreshing && (
                <div className="fixed top-20 left-1/2 -translate-x-1/2 z-50 flex items-center gap-2 px-4 py-2 bg-emerald-600/95 text-white text-xs font-bold rounded-full shadow-xl border border-emerald-400/40 backdrop-blur-md">
                    <span>✅ Live scores updated</span>
                </div>
            )}

            {/* Top Header Card */}
            <div className="bg-white/90 dark:bg-[#111827]/90 backdrop-blur-xl border border-slate-200 dark:border-white/10 rounded-3xl p-6 sm:p-7 shadow-sm dark:shadow-2xl relative overflow-hidden transition-colors">
                <div className="absolute -top-24 -right-24 w-60 h-60 bg-indigo-600/10 dark:bg-indigo-600/20 rounded-full blur-3xl pointer-events-none"></div>

                <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5 relative z-10">
                    <div>
                        <div className="flex items-center gap-3">
                            <span className="w-10 h-10 rounded-2xl bg-gradient-to-tr from-indigo-600 to-blue-600 text-white flex items-center justify-center shadow-lg shadow-indigo-600/30 shrink-0">
                                <Activity className="w-5 h-5" />
                            </span>
                            <div>
                                <h1 className="text-xl sm:text-2xl font-black text-slate-900 dark:text-white tracking-tight flex items-center gap-2">
                                    <span>Live Cricket Center</span>
                                    <span className="w-2 h-2 rounded-full bg-rose-500 animate-ping"></span>
                                </h1>
                                <p className="text-xs text-slate-600 dark:text-slate-400 mt-0.5 flex flex-wrap items-center gap-2">
                                    <span>Real-time ball-by-ball international & domestic scores</span>
                                    <span className="text-slate-300 dark:text-slate-600">•</span>
                                    <span>Updated at <strong className="text-indigo-600 dark:text-indigo-400 font-mono">{lastUpdated}</strong></span>
                                </p>
                            </div>
                        </div>
                    </div>

                    {/* Actions & Auto-refresh */}
                    <div className="flex items-center gap-3">
                        <button
                            type="button"
                            onClick={() => setAutoRefresh(!autoRefresh)}
                            className={`inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-bold border transition ${
                                autoRefresh
                                    ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/30 shadow-sm'
                                    : 'bg-slate-100 text-slate-700 border-slate-200 hover:bg-slate-200 dark:bg-white/5 dark:text-slate-400 dark:border-white/10 dark:hover:bg-white/10 dark:hover:text-white'
                            }`}
                        >
                            <span className={`w-2 h-2 rounded-full ${autoRefresh ? 'bg-emerald-500 dark:bg-emerald-400 animate-pulse' : 'bg-slate-400 dark:bg-slate-500'}`}></span>
                            Auto-refresh {autoRefresh ? 'ON' : 'OFF'}
                        </button>

                        <button
                            type="button"
                            onClick={() => fetchLatestData(true)}
                            disabled={isRefreshing}
                            className="inline-flex items-center gap-2 px-4 py-2 bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-500 hover:to-blue-500 text-white rounded-xl text-xs font-black shadow-lg shadow-indigo-600/30 transition disabled:opacity-50 transform active:scale-95"
                        >
                            <RefreshCw className={`w-3.5 h-3.5 ${isRefreshing ? 'animate-spin' : ''}`} />
                            {isRefreshing ? 'Refreshing...' : 'Refresh Score'}
                        </button>
                    </div>
                </div>

                {/* Search & Format Filter Bar */}
                <div className="mt-6 pt-5 border-t border-slate-200 dark:border-white/5 flex flex-col md:flex-row md:items-center justify-between gap-4 relative z-10">
                    {/* Search Field */}
                    <div className="relative flex-1 max-w-md">
                        <Search className="w-4 h-4 text-slate-400 dark:text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                        <input
                            type="text"
                            placeholder="Search team (e.g. India), venue, or player (e.g. Virat Kohli)..."
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            className="w-full pl-10 pr-12 py-2.5 text-xs bg-slate-50 dark:bg-slate-950/80 border border-slate-200 dark:border-white/10 rounded-xl text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 transition"
                        />
                        <div className="absolute right-3 top-1/2 -translate-y-1/2 flex items-center gap-1.5">
                            {isSearchingPlayers && (
                                <RefreshCw className="w-3.5 h-3.5 text-indigo-500 dark:text-indigo-400 animate-spin" />
                            )}
                            {searchQuery && (
                                <button
                                    onClick={() => {
                                        setSearchQuery('');
                                        setPlayerResults([]);
                                    }}
                                    className="text-slate-400 hover:text-slate-700 dark:hover:text-white transition p-0.5"
                                    title="Clear search"
                                >
                                    <X className="w-3.5 h-3.5" />
                                </button>
                            )}
                        </div>
                    </div>

                    {/* Format Filter Chips */}
                    <div className="flex items-center gap-2 overflow-x-auto pb-1 md:pb-0">
                        <span className="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mr-1 flex items-center gap-1">
                            <Filter className="w-3 h-3 text-indigo-500 dark:text-indigo-400" /> Format
                        </span>
                        {[
                            { id: 'all', label: 'All Formats' },
                            { id: 't20', label: 'T20' },
                            { id: 'odi', label: 'ODI' },
                            { id: 'test', label: 'Test' }
                        ].map((f) => (
                            <button
                                key={f.id}
                                type="button"
                                onClick={() => setSelectedFormat(f.id)}
                                className={`px-3.5 py-1.5 rounded-xl text-xs font-bold transition border ${
                                    selectedFormat === f.id
                                        ? 'bg-gradient-to-r from-indigo-600 to-blue-600 text-white border-transparent shadow-md shadow-indigo-600/30'
                                        : 'bg-slate-100 border-slate-200 text-slate-700 hover:bg-slate-200 dark:bg-white/5 dark:border-white/10 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-white'
                                }`}
                            >
                                {f.label}
                            </button>
                        ))}
                    </div>
                </div>

                {/* Cricketers Found Bar (Quick Profile Preview chips) */}
                {playerResults.length > 0 && (
                    <div className="mt-4 pt-3.5 border-t border-slate-200 dark:border-white/5 animate-in fade-in duration-200">
                        <div className="flex items-center justify-between mb-2">
                            <span className="text-[11px] font-black uppercase tracking-wider text-indigo-600 dark:text-indigo-400 flex items-center gap-1.5">
                                <Sparkles className="w-3.5 h-3.5 text-amber-500 dark:text-amber-400" /> Matching Cricketers ({playerResults.length})
                            </span>
                            <span className="text-[10px] text-slate-500 dark:text-slate-400">Click any cricketer to open career profile & records</span>
                        </div>
                        <div className="flex items-center gap-2.5 overflow-x-auto pb-1.5 scrollbar-thin">
                            {playerResults.map((player) => {
                                const pMatches = getMatchesForPlayer(player);
                                const hasLiveMatch = pMatches.some(m => m.status === 'live' || (Array.isArray(m.score) && m.score.length > 0));
                                return (
                                    <button
                                        key={player.id}
                                        type="button"
                                        onClick={() => handleOpenPlayerProfile(player)}
                                        className="flex items-center gap-2.5 px-3 py-2 rounded-xl bg-slate-50 dark:bg-slate-950/90 border border-slate-200 dark:border-white/10 hover:border-indigo-500/60 hover:bg-slate-100 dark:hover:bg-slate-900 transition-all shrink-0 text-left group shadow-sm dark:shadow-md"
                                    >
                                        <img
                                            src={player.avatar}
                                            alt={player.name}
                                            width="32"
                                            height="32"
                                            loading="lazy"
                                            decoding="async"
                                            className="w-8 h-8 rounded-lg object-cover border border-slate-200 dark:border-white/10 shrink-0 group-hover:scale-105 transition"
                                            onError={(e) => {
                                                e.target.onerror = null;
                                                e.target.src = `https://ui-avatars.com/api/?name=${encodeURIComponent(player.name)}&background=0D8ABC&color=fff`;
                                            }}
                                        />
                                        <div className="min-w-0 pr-1">
                                            <div className="flex items-center gap-1.5">
                                                <span className="text-xs font-black text-slate-900 dark:text-white group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition truncate">
                                                    {player.name}
                                                </span>
                                                <span className="text-[9px] font-bold px-1.5 py-0.2 rounded bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300">
                                                    {player.country}
                                                </span>
                                                {hasLiveMatch && (
                                                    <span className="text-[9px] font-black px-1.5 py-0.2 rounded bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/40 flex items-center gap-1 shrink-0">
                                                        <span className="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                                        Match Live
                                                    </span>
                                                )}
                                            </div>
                                            <p className="text-[10px] text-slate-500 dark:text-slate-400 truncate">
                                                {player.role}
                                            </p>
                                        </div>
                                        <ChevronRight className="w-3.5 h-3.5 text-slate-400 dark:text-slate-500 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition shrink-0 ml-1" />
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>

            {/* Active Section Banner Header (Seamless with Top Navbar) */}
            <div className="flex flex-wrap items-center justify-between gap-3 px-1 py-1">
                <div className="flex flex-wrap items-center gap-3">
                    {currentSection === 'local' ? (
                        <div className="inline-flex items-center gap-2 px-4 py-2 rounded-2xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 font-black text-sm shadow-lg shadow-emerald-500/5">
                            <Shield className="w-4 h-4 text-emerald-400" />
                            <span>🏏 Local Cricket Arena</span>
                        </div>
                    ) : (
                        <div className="inline-flex items-center gap-2 px-4 py-2 rounded-2xl bg-indigo-500/10 border border-indigo-500/30 text-indigo-400 font-black text-sm shadow-lg shadow-indigo-500/5">
                            <Globe className="w-4 h-4 text-indigo-400" />
                            <span>🌍 International Cricket</span>
                        </div>
                    )}

                    {/* Direct Home Page News & Articles Action Pill */}
                    <a
                        href="/articles"
                        className="inline-flex items-center gap-2 px-3.5 py-2 rounded-2xl bg-gradient-to-r from-amber-500/20 via-orange-500/20 to-amber-500/10 hover:from-amber-500/30 hover:to-orange-500/30 border border-amber-500/40 text-amber-300 font-black text-xs sm:text-sm shadow-md transition transform hover:scale-105"
                    >
                        <Newspaper className="w-3.5 h-3.5 text-amber-400" />
                        <span>📰 Cricket News & Articles</span>
                        <span className="px-1.5 py-0.5 rounded-full text-[9px] bg-amber-500 text-slate-950 font-black uppercase tracking-wider">
                            New
                        </span>
                    </a>
                </div>
                <div className="text-xs text-slate-400 font-medium hidden sm:block">
                    {currentSection === 'local'
                        ? 'Grassroots, Turf & Club Cricket'
                        : 'Worldwide ICC & Domestic Matches • Real-Time Ball-by-Ball'}
                </div>
            </div>

            {/* Sub-Navigation Tabs (Live, Upcoming, Recent Results, Archives, Articles) */}
            <div className="bg-white/90 dark:bg-[#111827]/80 backdrop-blur-md rounded-2xl shadow-sm dark:shadow-xl border border-slate-200 dark:border-white/10 p-1.5 transition-colors">
                <nav className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-2" aria-label="Tabs">
                    {/* Live Matches */}
                    <button
                        type="button"
                        onClick={() => handleTabChange('live')}
                        className={`flex items-center justify-center gap-2 py-3 px-3 rounded-xl text-xs sm:text-sm font-black transition ${
                            activeTab === 'live'
                                ? 'bg-gradient-to-r from-rose-600/25 to-red-600/20 text-rose-600 dark:text-rose-300 border border-rose-500/40 shadow-lg shadow-rose-600/20'
                                : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100 dark:text-slate-400 dark:hover:text-white dark:hover:bg-white/5'
                        }`}
                    >
                        <span className="relative flex h-2.5 w-2.5">
                            {sectionLive.length > 0 && (
                                <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                            )}
                            <span className={`relative inline-flex rounded-full h-2.5 w-2.5 ${sectionLive.length > 0 ? 'bg-rose-500' : 'bg-slate-400 dark:bg-slate-600'}`}></span>
                        </span>
                        <span>Live Matches</span>
                    </button>

                    {/* Upcoming Matches */}
                    <button
                        type="button"
                        onClick={() => handleTabChange('upcoming')}
                        className={`flex items-center justify-center gap-2 py-3 px-3 rounded-xl text-xs sm:text-sm font-black transition ${
                            activeTab === 'upcoming'
                                ? 'bg-gradient-to-r from-indigo-600/25 to-blue-600/20 text-indigo-600 dark:text-indigo-300 border border-indigo-500/40 shadow-lg shadow-indigo-600/20'
                                : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100 dark:text-slate-400 dark:hover:text-white dark:hover:bg-white/5'
                        }`}
                    >
                        <Calendar className="w-4 h-4 text-indigo-500 dark:text-indigo-400" />
                        <span>Upcoming</span>
                    </button>

                    {/* Recent Results (Past 2 Days) */}
                    <button
                        type="button"
                        onClick={() => handleTabChange('recent')}
                        className={`flex items-center justify-center gap-2 py-3 px-3 rounded-xl text-xs sm:text-sm font-black transition ${
                            activeTab === 'recent'
                                ? 'bg-gradient-to-r from-blue-600/25 to-cyan-600/20 text-blue-600 dark:text-blue-300 border border-blue-500/40 shadow-lg shadow-blue-600/20'
                                : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100 dark:text-slate-400 dark:hover:text-white dark:hover:bg-white/5'
                        }`}
                    >
                        <Trophy className="w-4 h-4 text-blue-500 dark:text-blue-400" />
                        <div className="flex flex-col items-center">
                            <span>Recent Results</span>
                            <span className="text-[10px] font-medium text-slate-500 dark:text-blue-300/80 -mt-0.5">(Past 2 Days)</span>
                        </div>
                    </button>

                    {/* Archives (Series-wise) */}
                    <button
                        type="button"
                        onClick={() => handleTabChange('archives')}
                        className={`flex items-center justify-center gap-2 py-3 px-3 rounded-xl text-xs sm:text-sm font-black transition ${
                            activeTab === 'archives'
                                ? 'bg-gradient-to-r from-amber-600/25 to-yellow-600/20 text-amber-600 dark:text-amber-300 border border-amber-500/40 shadow-lg shadow-amber-600/20'
                                : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100 dark:text-slate-400 dark:hover:text-white dark:hover:bg-white/5'
                        }`}
                    >
                        <Archive className="w-4 h-4 text-amber-500 dark:text-amber-400" />
                        <div className="flex flex-col items-center">
                            <span>Archives</span>
                            <span className="text-[10px] font-medium text-slate-500 dark:text-amber-300/80 -mt-0.5">(Series-wise)</span>
                        </div>
                    </button>

                    {/* Cricket News & Articles Tab */}
                    <a
                        href="/articles"
                        className="col-span-2 sm:col-span-1 flex items-center justify-center gap-2 py-3 px-3 rounded-xl text-xs sm:text-sm font-black text-amber-600 dark:text-amber-400 hover:text-amber-700 dark:hover:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-500/10 transition border border-dashed border-amber-500/40 group"
                    >
                        <Newspaper className="w-4 h-4 text-amber-500 dark:text-amber-400 group-hover:scale-110 transition" />
                        <span>News & Articles</span>
                        <span className="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-amber-500 text-slate-950">
                            HOT
                        </span>
                    </a>
                </nav>
            </div>

            {/* Google AdSense / Sponsor Leaderboard Banner */}
            <AdSlot type="leaderboard" slotId="livescores-top-leaderboard" />

            {/* Series Filter & Selector Bar */}
            {seriesStats.length > 0 && (
                <div className="bg-white/90 dark:bg-[#111827]/80 rounded-2xl shadow-sm dark:shadow-xl border border-slate-200 dark:border-white/10 p-4 space-y-3">
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <div className="p-1.5 bg-amber-500/10 text-amber-600 dark:text-amber-400 rounded-lg border border-amber-500/20">
                                <Trophy className="w-4 h-4" />
                            </div>
                            <span className="text-xs font-black uppercase text-slate-900 dark:text-white tracking-wider">
                                Series & Tournaments
                            </span>
                        </div>

                        {selectedSeries !== 'all' && (
                            <button
                                type="button"
                                onClick={() => handleSeriesSelect('all')}
                                className="inline-flex items-center gap-1.5 text-xs font-black text-indigo-600 dark:text-indigo-400 hover:text-indigo-500 dark:hover:text-indigo-300 transition"
                            >
                                <X className="w-3.5 h-3.5" />
                                Clear Series Filter (View All)
                            </button>
                        )}
                    </div>

                    {/* Quick Horizontal Series Pills */}
                    <div className="flex items-center gap-2 overflow-x-auto pb-1.5 pt-0.5 scrollbar-thin">
                        <button
                            type="button"
                            onClick={() => handleSeriesSelect('all')}
                            className={`shrink-0 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-black transition border ${
                                selectedSeries === 'all'
                                    ? 'bg-gradient-to-r from-indigo-600 to-blue-600 text-white border-transparent shadow-lg shadow-indigo-600/30'
                                    : 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200 dark:bg-slate-950/70 dark:border-white/10 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-white'
                            }`}
                        >
                            <span>All Series</span>
                        </button>

                        {seriesStats.map((s) => {
                            const isSelected = selectedSeries.toLowerCase() === s.name.toLowerCase();
                            return (
                                <button
                                    key={s.name}
                                    type="button"
                                    onClick={() => handleSeriesSelect(isSelected ? 'all' : s.name)}
                                    className={`shrink-0 inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-bold transition border ${
                                        isSelected
                                            ? 'bg-gradient-to-r from-indigo-600 to-blue-600 text-white border-transparent shadow-lg shadow-indigo-600/30'
                                            : 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200 dark:bg-slate-950/70 dark:border-white/10 dark:text-slate-300 dark:hover:bg-indigo-600/10 dark:hover:text-indigo-300 dark:hover:border-indigo-500/30'
                                    }`}
                                >
                                    <Trophy className={`w-3.5 h-3.5 shrink-0 ${isSelected ? 'text-amber-300' : 'text-amber-500 dark:text-amber-400'}`} />
                                    <span className="truncate max-w-[220px]">{s.name}</span>
                                </button>
                            );
                        })}
                    </div>
                </div>
            )}

            {/* Active Selected Series Banner */}
            {selectedSeries !== 'all' && (
                <div className="bg-gradient-to-r from-indigo-50 via-white to-blue-50 dark:from-indigo-950/60 dark:via-slate-900 dark:to-indigo-950/60 border border-indigo-200 dark:border-indigo-500/30 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-md dark:shadow-xl">
                    <div className="flex items-center gap-3">
                        <div className="p-2.5 bg-gradient-to-tr from-indigo-600 to-blue-600 text-white rounded-xl shadow-lg shadow-indigo-600/30">
                            <Trophy className="w-5 h-5 text-amber-300" />
                        </div>
                        <div>
                            <div className="flex items-center gap-2 flex-wrap">
                                <span className="text-[10px] font-black uppercase tracking-wider text-indigo-600 dark:text-indigo-400">Showing Series</span>
                                {isFetchingSeries ? (
                                    <span className="text-[10px] font-bold text-indigo-600 dark:text-indigo-300 flex items-center gap-1.5 px-2 py-0.5 rounded bg-indigo-100 dark:bg-indigo-500/20 border border-indigo-200 dark:border-indigo-500/30">
                                        <span className="w-1.5 h-1.5 rounded-full bg-indigo-500 animate-ping"></span>
                                        <span>Fetching Live API...</span>
                                    </span>
                                ) : (
                                    <span className="text-[10px] font-bold text-emerald-700 dark:text-emerald-300 flex items-center gap-1.5 px-2 py-0.5 rounded bg-emerald-100 dark:bg-emerald-500/20 border border-emerald-200 dark:border-emerald-500/30">
                                        <span className="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        <span>Live Feed Connected</span>
                                    </span>
                                )}
                            </div>
                            <h2 className="text-base font-black text-slate-900 dark:text-white mt-0.5">
                                {selectedSeries}
                            </h2>
                        </div>
                    </div>

                    <button
                        type="button"
                        onClick={() => handleSeriesSelect('all')}
                        className="inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 dark:bg-white/10 dark:hover:bg-white/20 dark:text-white rounded-xl text-xs font-bold border border-slate-200 dark:border-white/10 transition"
                    >
                        <X className="w-4 h-4" />
                        Show All Series
                    </button>
                </div>
            )}

            {/* Inline Refreshing Banner */}
            {isRefreshing && (
                <div className="flex items-center justify-center gap-2.5 py-3 px-4 rounded-2xl bg-indigo-500/10 border border-indigo-500/25 text-indigo-300 text-xs font-bold animate-pulse">
                    <RefreshCw className="w-4 h-4 animate-spin text-amber-400" />
                    <span>Fetching live ball-by-ball updates from cricket engine...</span>
                </div>
            )}

            {/* Matches Cards Grid */}
            {filteredMatches.length > 0 ? (
                selectedSeries === 'all' ? (
                    /* Grouped Series-wise View */
                    <div className={`space-y-8 transition-opacity duration-300 ${isRefreshing ? 'opacity-60' : 'opacity-100'}`}>
                        {matchesGroupedBySeries.map(({ seriesName, matches }) => (
                            <div key={seriesName} className="space-y-4">
                                {/* Series Header (Fully Mobile Responsive, No Button Overlapping) */}
                                <div className="bg-white/90 dark:bg-[#111827]/90 px-3.5 py-3 sm:px-5 sm:py-3.5 rounded-2xl border border-slate-200 dark:border-white/10 shadow-sm dark:shadow-xl flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3">
                                    <div className="flex items-center justify-between sm:justify-start gap-2.5 min-w-0 w-full sm:w-auto">
                                        <div className="flex items-center gap-2 min-w-0">
                                            <div className="p-1.5 bg-amber-500/10 text-amber-600 dark:text-amber-400 rounded-lg border border-amber-500/20 shrink-0">
                                                <Trophy className="w-4 h-4" />
                                            </div>
                                            <h3 className="font-black text-slate-900 dark:text-white text-xs sm:text-sm truncate max-w-[210px] sm:max-w-md" title={seriesName}>
                                                {seriesName}
                                            </h3>
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-1.5 sm:gap-2 shrink-0 self-end sm:self-auto flex-wrap">
                                        {matches[0]?.tournament_url ? (
                                            <>
                                                <a
                                                    href={`${matches[0].tournament_url}?tab=table`}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 bg-amber-500/10 hover:bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-500/30 rounded-xl text-[11px] sm:text-xs font-bold transition"
                                                >
                                                    <Trophy className="w-3 h-3 sm:w-3.5 sm:h-3.5 text-amber-500 dark:text-amber-400" />
                                                    <span>Points Table</span>
                                                </a>
                                                <a
                                                    href={`${matches[0].tournament_url}?tab=fixtures`}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 rounded-xl text-[11px] sm:text-xs font-bold transition"
                                                >
                                                    <Calendar className="w-3 h-3 sm:w-3.5 sm:h-3.5 text-indigo-500 dark:text-indigo-400" />
                                                    <span>Schedule</span>
                                                </a>
                                                <a
                                                    href={`${matches[0].tournament_url}?tab=stats`}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 rounded-xl text-[11px] sm:text-xs font-bold transition"
                                                >
                                                    <TrendingUp className="w-3 h-3 sm:w-3.5 sm:h-3.5 text-emerald-500 dark:text-emerald-400" />
                                                    <span>Stats</span>
                                                </a>
                                                <a
                                                    href={`${matches[0].tournament_url}?tab=squads`}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 bg-sky-500/10 hover:bg-sky-500/20 text-sky-700 dark:text-sky-300 border border-sky-500/30 rounded-xl text-[11px] sm:text-xs font-bold transition"
                                                >
                                                    <span>Squads</span>
                                                </a>
                                                <a
                                                    href={`${matches[0].tournament_url}?tab=home`}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white dark:bg-indigo-500/20 dark:hover:bg-indigo-600 dark:text-indigo-300 dark:hover:text-white rounded-xl text-[11px] sm:text-xs font-bold transition"
                                                >
                                                    <span>Hub</span>
                                                    <ChevronRight className="w-3 h-3 sm:w-3.5 sm:h-3.5" />
                                                </a>
                                            </>
                                        ) : (
                                            <>
                                                {isTournamentWithPointsTable(seriesName) && (
                                                    <button
                                                        type="button"
                                                        onClick={() => openPointsTableModal(seriesName, matches[0])}
                                                        className="inline-flex items-center gap-1 px-2.5 py-1.5 bg-amber-500/10 hover:bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-500/30 rounded-xl text-[11px] sm:text-xs font-bold transition"
                                                        title="View Series Points Table"
                                                    >
                                                        <Trophy className="w-3 h-3 sm:w-3.5 sm:h-3.5 text-amber-500 dark:text-amber-400" />
                                                        <span>Points Table</span>
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => openScheduleModal(seriesName, matches[0])}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 rounded-xl text-[11px] sm:text-xs font-bold transition"
                                                    title="View Series Schedule & Upcoming Matches"
                                                >
                                                    <Calendar className="w-3 h-3 sm:w-3.5 sm:h-3.5 text-indigo-500 dark:text-indigo-400" />
                                                    <span>Schedule</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => handleSeriesSelect(seriesName)}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white dark:bg-indigo-500/20 dark:hover:bg-indigo-600 dark:text-indigo-300 dark:hover:text-white rounded-xl text-[11px] sm:text-xs font-bold transition"
                                                >
                                                    <span>Matches</span>
                                                    <ChevronRight className="w-3 h-3 sm:w-3.5 sm:h-3.5" />
                                                </button>
                                            </>
                                        )}
                                    </div>
                                </div>

                                {/* Match Cards in this Series */}
                                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                                    {matches.map((match) => (
                                        <MatchCard
                                            key={match.id}
                                            match={match}
                                            type={activeTab}
                                            onSelectSeries={handleSeriesSelect}
                                            onOpenPointsTable={(series, m) => openPointsTableModal(series, m)}
                                            onOpenSchedule={(series, m) => openScheduleModal(series, m)}
                                            onQuickScorecard={() => openScorecardModal(match)}
                                            highlightedPlayer={playerResults[0] || null}
                                        />
                                    ))}
                                </div>
                            </div>
                        ))}
                    </div>
                ) : (
                    /* Filtered by Selected Series Grid */
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                        {filteredMatches.map((match) => (
                            <MatchCard
                                key={match.id}
                                match={match}
                                type={activeTab}
                                onSelectSeries={handleSeriesSelect}
                                onOpenPointsTable={(series, m) => openPointsTableModal(series, m)}
                                onOpenSchedule={(series, m) => openScheduleModal(series, m)}
                                onQuickScorecard={() => openScorecardModal(match)}
                                highlightedPlayer={playerResults[0] || null}
                            />
                        ))}
                    </div>
                )
            ) : playerResults.length > 0 ? (
                /* Player Search Results Showcase when match list is empty */
                <div className="bg-white/90 dark:bg-[#111827]/90 rounded-3xl p-6 sm:p-8 shadow-sm dark:shadow-xl border border-slate-200 dark:border-indigo-500/30 text-left animate-in fade-in duration-200">
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-6 border-b border-slate-200 dark:border-white/10">
                        <div className="flex items-center gap-3">
                            <div className="w-12 h-12 rounded-2xl bg-indigo-50 dark:bg-indigo-500/20 border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400">
                                <User className="w-6 h-6" />
                            </div>
                            <div>
                                <span className="text-[10px] font-black uppercase text-indigo-600 dark:text-indigo-400 tracking-wider flex items-center gap-1.5">
                                    <Sparkles className="w-3.5 h-3.5 text-amber-500 dark:text-amber-400" /> Cricketer Career Search
                                </span>
                                <h3 className="text-lg font-black text-slate-900 dark:text-white">
                                    {playerResults.length} Player{playerResults.length > 1 ? 's' : ''} found matching "{searchQuery}"
                                </h3>
                            </div>
                        </div>
                        <span className="text-xs text-slate-500 dark:text-slate-400">
                            Click any player card to view career statistics & records
                        </span>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mt-6">
                        {playerResults.map((player) => {
                            const pMatches = getMatchesForPlayer(player);
                            return (
                                <div
                                    key={player.id}
                                    onClick={() => handleOpenPlayerProfile(player)}
                                    className="p-4 rounded-2xl bg-slate-50 dark:bg-slate-950/70 border border-slate-200 dark:border-white/10 hover:border-indigo-500/60 hover:bg-slate-100 dark:hover:bg-slate-900/90 transition-all cursor-pointer group flex items-center justify-between gap-4 shadow-sm hover:shadow-indigo-500/10"
                                >
                                    <div className="flex items-center gap-3.5 min-w-0">
                                        <img
                                            src={player.avatar}
                                            alt={player.name}
                                            width="56"
                                            height="56"
                                            loading="lazy"
                                            decoding="async"
                                            className="w-14 h-14 rounded-2xl object-cover border border-slate-200 dark:border-white/10 bg-slate-100 dark:bg-slate-900 shrink-0 group-hover:scale-105 transition"
                                            onError={(e) => {
                                                e.target.onerror = null;
                                                e.target.src = `https://ui-avatars.com/api/?name=${encodeURIComponent(player.name)}&background=0D8ABC&color=fff`;
                                            }}
                                        />
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-2 mb-0.5">
                                                <h4 className="text-sm font-black text-slate-900 dark:text-white group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition truncate">
                                                    {player.name}
                                                </h4>
                                                <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300">
                                                    {player.country}
                                                </span>
                                            </div>
                                            <p className="text-xs text-slate-500 dark:text-slate-400 truncate">
                                                {player.role} • {player.batting_style}
                                            </p>
                                            {pMatches.length > 0 ? (
                                                <div className="mt-1 flex items-center gap-1.5 text-[11px] text-emerald-600 dark:text-emerald-400 font-bold truncate">
                                                    <Radio className="w-3 h-3 text-rose-500 animate-pulse shrink-0" />
                                                    <span className="truncate">{pMatches[0].name} ({pMatches[0].status_text || pMatches[0].status})</span>
                                                </div>
                                            ) : player.highlights && (
                                                <p className="text-[11px] text-amber-600 dark:text-amber-400 font-semibold truncate mt-1">
                                                    ★ {player.highlights}
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        className="px-3.5 py-2 rounded-xl bg-indigo-50 dark:bg-indigo-600/20 group-hover:bg-indigo-600 text-indigo-600 dark:text-indigo-300 group-hover:text-white border border-indigo-200 dark:border-indigo-500/30 text-xs font-bold transition shrink-0 flex items-center gap-1 shadow-sm"
                                    >
                                        <span>Profile</span>
                                        <ChevronRight className="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            );
                        })}
                    </div>
                </div>
            ) : (
                <div className="bg-white/90 dark:bg-[#111827]/80 rounded-3xl p-12 text-center shadow-sm dark:shadow-xl border border-slate-200 dark:border-white/10">
                    <div className="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-slate-100 dark:bg-white/5 text-slate-500 dark:text-slate-400 mb-3 border border-slate-200 dark:border-white/5">
                        {activeTab === 'live' && <Radio className="w-7 h-7 text-rose-500 animate-pulse" />}
                        {activeTab === 'upcoming' && <Calendar className="w-7 h-7 text-indigo-500 dark:text-indigo-400" />}
                        {activeTab === 'recent' && <Trophy className="w-7 h-7 text-blue-500 dark:text-blue-400" />}
                        {activeTab === 'archives' && <Archive className="w-7 h-7 text-amber-500 dark:text-amber-400" />}
                    </div>
                    <h3 className="text-base font-bold text-slate-900 dark:text-white mb-1">
                        {selectedSeries !== 'all'
                            ? `No matches found for ${selectedSeries}`
                            : searchQuery || selectedFormat !== 'all'
                                ? 'No matches match your filter criteria'
                                : activeTab === 'live'
                                    ? (currentSection === 'local' ? 'No live local matches in progress right now' : 'No live international matches in progress right now')
                                    : activeTab === 'upcoming'
                                        ? (currentSection === 'local' ? 'No upcoming local matches scheduled' : 'No upcoming international matches scheduled')
                                        : activeTab === 'archives'
                                            ? (currentSection === 'local' ? 'No archived local tournament matches' : 'No archived international series matches')
                                            : (currentSection === 'local' ? 'No recent local match results in the past 2 days' : 'No recent international results in the past 2 days')}
                    </h3>
                    <p className="text-xs text-slate-500 dark:text-slate-400 max-w-sm mx-auto mb-4">
                        {selectedSeries !== 'all'
                            ? 'Try clearing the series filter to see all matches.'
                            : searchQuery
                                ? 'Try searching with another team or format keyword'
                                : activeTab === 'recent'
                                    ? 'Older tournament matches are stored safely in the Archives tab.'
                                    : 'Check back soon or hit refresh to see the latest schedules.'}
                    </p>
                    {selectedSeries !== 'all' && (
                        <button
                            type="button"
                            onClick={() => handleSeriesSelect('all')}
                            className="inline-flex items-center gap-1.5 px-4 py-2 bg-gradient-to-r from-indigo-600 to-blue-600 text-white text-xs font-bold rounded-xl shadow-lg shadow-indigo-600/30 transition"
                        >
                            <X className="w-3.5 h-3.5" />
                            Show All Series
                        </button>
                    )}
                </div>
            )}

            <AdSlot type="infeed" slotId="livescores-bottom-infeed" />

            {/* Quick Scorecard Modal */}
            {modalMatch && (
                <div className="fixed inset-0 z-50 overflow-y-auto bg-black/60 dark:bg-black/80 backdrop-blur-md flex items-center justify-center p-4">
                    <div className="bg-white dark:bg-[#111827] border border-slate-200 dark:border-white/10 rounded-3xl shadow-2xl max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                        {/* Modal Header */}
                        <div className="p-5 border-b border-slate-200 dark:border-white/10 flex items-center justify-between bg-slate-50 dark:bg-slate-950/70">
                            <div>
                                <span className="text-[11px] font-black uppercase text-indigo-600 dark:text-indigo-400 tracking-wider">
                                    {modalMatch.matchType || 'Match Preview'}
                                </span>
                                <h3 className="font-black text-slate-900 dark:text-white text-base leading-tight mt-0.5 truncate">
                                    {modalMatch.name}
                                </h3>
                            </div>
                            <button
                                onClick={() => setModalMatch(null)}
                                className="p-1.5 rounded-xl text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 transition"
                            >
                                <X className="w-5 h-5" />
                            </button>
                        </div>

                        {/* Modal Body */}
                        <div className="p-6 overflow-y-auto space-y-4">
                            {modalMatch.score && modalMatch.score.length > 0 && (
                                <div className="bg-slate-50 dark:bg-slate-950/80 border border-slate-200 dark:border-white/5 rounded-2xl p-4">
                                    <h4 className="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Scores</h4>
                                    <div className="space-y-2">
                                        {modalMatch.score.map((inn, idx) => {
                                            const innOvers = formatCricketOvers(inn.overs ?? inn.o);
                                            const hasInnOvers = Boolean(innOvers);
                                            const rawScore = inn.display_score || `${inn.runs ?? inn.r ?? 0}/${inn.wickets ?? inn.w ?? 0}`;
                                            const innScore = normalizeScoreString(rawScore).replace(/\s*\([\d.]+\s*(?:ov(?:ers?)?)?\)/gi, '').trim();
                                            return (
                                                <div key={idx} className="flex justify-between items-center text-sm py-1.5 border-b border-slate-200 dark:border-white/5 last:border-0">
                                                    <span className="font-bold text-slate-800 dark:text-slate-200">{inn.batting_team || inn.inning || `Innings ${idx + 1}`}</span>
                                                    <span className="font-black text-slate-900 dark:text-white font-mono">
                                                        {innScore}
                                                        {hasInnOvers && <span className="text-xs font-bold text-sky-600 dark:text-sky-400 ml-1.5 font-mono">({innOvers} ov)</span>}
                                                    </span>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}

                            {modalMatch.status_text && (
                                <div className="p-3.5 bg-amber-500/10 dark:bg-amber-500/15 border border-amber-500/25 dark:border-amber-500/30 rounded-2xl text-xs font-bold text-amber-700 dark:text-amber-300 flex items-center gap-2">
                                    <Shield className="w-4 h-4 text-amber-500 dark:text-amber-400 shrink-0" />
                                    <span>{modalMatch.status_text}</span>
                                </div>
                            )}

                            {scorecardData?.data?.player_of_the_match && (
                                <div className="p-3 bg-gradient-to-r from-amber-500/15 via-amber-400/10 to-yellow-500/5 border border-amber-500/30 rounded-2xl flex items-center justify-between gap-3 shadow-xs">
                                    <div className="flex items-center gap-2.5 min-w-0">
                                        <div className="p-1.5 bg-amber-500 text-slate-950 rounded-lg shrink-0">
                                            <Trophy className="w-4 h-4" />
                                        </div>
                                        <div className="min-w-0">
                                            <span className="text-[10px] font-black uppercase text-amber-600 dark:text-amber-400 tracking-wider block">Player of the Match</span>
                                            <p className="text-xs font-black text-slate-900 dark:text-white truncate">
                                                {scorecardData.data.player_of_the_match.name}
                                                {scorecardData.data.player_of_the_match.stats && (
                                                    <span className="font-semibold text-amber-600 dark:text-amber-300 ml-1">({scorecardData.data.player_of_the_match.stats})</span>
                                                )}
                                            </p>
                                        </div>
                                    </div>
                                    <span className="text-[10px] font-bold text-amber-700 dark:text-amber-300 bg-amber-500/20 border border-amber-500/30 px-2 py-0.5 rounded-md shrink-0">
                                        Man of the Match
                                    </span>
                                </div>
                            )}

                            {loadingScorecard ? (
                                <div className="py-10">
                                    <CricketLoader compact label="Fetching real-time scorecard..." />
                                </div>
                            ) : scorecardData && scorecardData.data ? (
                                <div className="space-y-4">
                                    {scorecardData.data.batting && scorecardData.data.batting.length > 0 && (
                                        <div className="border border-slate-200 dark:border-white/5 rounded-2xl overflow-hidden bg-slate-50 dark:bg-slate-950/60">
                                            <div className="bg-slate-100 dark:bg-white/5 px-4 py-2.5 text-xs font-bold text-slate-700 dark:text-slate-300">Batting</div>
                                            <table className="min-w-full divide-y divide-slate-200 dark:divide-white/5 text-xs">
                                                <thead className="bg-white/50 dark:bg-white/[0.02] font-semibold text-slate-500 dark:text-slate-400">
                                                    <tr>
                                                        <th className="px-4 py-2 text-left">Batter</th>
                                                        <th className="px-3 py-2 text-right">R</th>
                                                        <th className="px-3 py-2 text-right">B</th>
                                                        <th className="px-3 py-2 text-right">4s</th>
                                                        <th className="px-3 py-2 text-right">6s</th>
                                                        <th className="px-3 py-2 text-right">SR</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-slate-200 dark:divide-white/5">
                                                    {scorecardData.data.batting.map((player, pIdx) => (
                                                        <tr key={pIdx}>
                                                            <td className="px-4 py-2 font-bold text-slate-900 dark:text-white">
                                                                {player.name}
                                                                <span className="block text-[10px] text-slate-500 dark:text-slate-400 font-normal">{player.out || player.dismissal || 'not out'}</span>
                                                            </td>
                                                            <td className="px-3 py-2 text-right font-black text-slate-900 dark:text-white font-mono">{player.runs ?? 0}</td>
                                                            <td className="px-3 py-2 text-right text-slate-500 dark:text-slate-400 font-mono">{player.balls ?? 0}</td>
                                                            <td className="px-3 py-2 text-right text-slate-500 dark:text-slate-400 font-mono">{player.fours ?? 0}</td>
                                                            <td className="px-3 py-2 text-right text-slate-500 dark:text-slate-400 font-mono">{player.sixes ?? 0}</td>
                                                            <td className="px-3 py-2 text-right text-sky-600 dark:text-sky-400 font-semibold font-mono">{player.strikeRate ?? player.sr ?? 0}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>
                            ) : (
                                <p className="text-center text-xs text-slate-400 py-4">Scorecard details available in full Match Center.</p>
                            )}
                        </div>

                        {/* Modal Footer */}
                        <div className="p-4 bg-slate-50 dark:bg-slate-950/80 border-t border-slate-200 dark:border-white/10 flex justify-end">
                            <a
                                href={modalMatch.is_local ? (modalMatch.match_url || `/matches/${modalMatch.local_id || String(modalMatch.id).replace('local_', '')}`) : `/live-scores/${modalMatch.id}?tab=${activeTab || 'live'}`}
                                className="px-5 py-2.5 bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-500 hover:to-blue-500 text-white rounded-xl text-xs font-black shadow-lg shadow-indigo-600/30 transition"
                            >
                                Open Full Match Center & Scorecard →
                            </a>
                        </div>
                    </div>
                </div>
            )}

            {/* Player Career Profile Modal */}
            {selectedPlayer && (
                <div className="fixed inset-0 z-50 overflow-y-auto bg-black/60 dark:bg-black/85 backdrop-blur-md flex items-center justify-center p-4">
                    <div className="bg-white dark:bg-[#111827] border border-slate-200 dark:border-white/10 rounded-3xl shadow-2xl max-w-3xl w-full max-h-[92vh] flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                        {/* Modal Header */}
                        <div className="p-5 border-b border-slate-200 dark:border-white/10 flex items-center justify-between bg-slate-50 dark:bg-slate-950/80">
                            <div className="flex items-center gap-3">
                                <div className="w-10 h-10 rounded-2xl bg-indigo-50 dark:bg-indigo-500/20 border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400">
                                    <User className="w-5 h-5" />
                                </div>
                                <div>
                                    <span className="text-[10px] font-black uppercase tracking-wider text-indigo-600 dark:text-indigo-400 flex items-center gap-1.5">
                                        <Sparkles className="w-3 h-3 text-amber-500 dark:text-amber-400" /> Cricketer Career Profile
                                    </span>
                                    <h3 className="font-black text-slate-900 dark:text-white text-base leading-tight mt-0.5">
                                        {selectedPlayer.name}
                                    </h3>
                                </div>
                            </div>
                            <button
                                onClick={() => {
                                    setSelectedPlayer(null);
                                    setPlayerProfileData(null);
                                }}
                                className="p-2 text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 rounded-xl transition"
                                title="Close profile"
                            >
                                <X className="w-5 h-5" />
                            </button>
                        </div>

                        {/* Modal Body */}
                        <div className="p-5 sm:p-6 overflow-y-auto space-y-6 flex-1">
                            {loadingPlayerProfile ? (
                                <div className="py-10">
                                    <CricketLoader label={`Loading ${selectedPlayer.name}'s records & statistics...`} />
                                </div>
                            ) : playerProfileData ? (
                                <>
                                    {/* Player Hero Card */}
                                    <div className="p-5 rounded-2xl bg-gradient-to-br from-indigo-50 via-white to-slate-50 dark:from-indigo-950/40 dark:via-slate-900 dark:to-slate-950 border border-slate-200 dark:border-white/10 flex flex-col sm:flex-row items-center sm:items-start gap-5">
                                        <div className="relative shrink-0">
                                            <img
                                                src={playerProfileData.image || selectedPlayer.avatar}
                                                alt={playerProfileData.name}
                                                width="96"
                                                height="96"
                                                decoding="async"
                                                className="w-24 h-24 rounded-2xl object-cover border-2 border-indigo-400/50 dark:border-indigo-500/40 shadow-xl bg-slate-100 dark:bg-slate-950"
                                                onError={(e) => {
                                                    e.target.onerror = null;
                                                    e.target.src = `https://ui-avatars.com/api/?name=${encodeURIComponent(playerProfileData.name)}&background=0D8ABC&color=fff&size=200`;
                                                }}
                                            />
                                            <span className="absolute -bottom-2 -right-2 px-2 py-0.5 text-[9px] font-black bg-indigo-600 text-white rounded-md shadow-md uppercase tracking-wider">
                                                {playerProfileData.personal_info?.role || selectedPlayer.role}
                                            </span>
                                        </div>

                                        <div className="flex-1 text-center sm:text-left min-w-0">
                                            <div className="flex flex-wrap items-center justify-center sm:justify-start gap-2 mb-1.5">
                                                <h2 className="text-xl font-black text-slate-900 dark:text-white">{playerProfileData.name}</h2>
                                                <span className="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10">
                                                    {selectedPlayer.country}
                                                </span>
                                            </div>

                                            {playerProfileData.highlights && (
                                                <p className="text-xs text-amber-600 dark:text-amber-300 font-bold mb-3 flex items-center justify-center sm:justify-start gap-1.5">
                                                    <Award className="w-3.5 h-3.5 text-amber-500 dark:text-amber-400 shrink-0" />
                                                    <span>{playerProfileData.highlights}</span>
                                                </p>
                                            )}

                                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-2.5 pt-2 border-t border-slate-200 dark:border-white/5 text-[11px]">
                                                <div>
                                                    <span className="text-slate-500 block text-[10px] uppercase font-bold">Batting Style</span>
                                                    <span className="text-slate-800 dark:text-slate-200 font-semibold">{playerProfileData.personal_info?.batting_style || 'N/A'}</span>
                                                </div>
                                                <div>
                                                    <span className="text-slate-500 block text-[10px] uppercase font-bold">Bowling Style</span>
                                                    <span className="text-slate-800 dark:text-slate-200 font-semibold">{playerProfileData.personal_info?.bowling_style || 'N/A'}</span>
                                                </div>
                                                <div>
                                                    <span className="text-slate-500 block text-[10px] uppercase font-bold">Born / Age</span>
                                                    <span className="text-slate-800 dark:text-slate-200 font-semibold">{playerProfileData.personal_info?.born || 'N/A'}</span>
                                                </div>
                                                <div>
                                                    <span className="text-slate-500 block text-[10px] uppercase font-bold">Birth Place</span>
                                                    <span className="text-slate-800 dark:text-slate-200 font-semibold">{playerProfileData.personal_info?.birth_place || 'N/A'}</span>
                                                </div>
                                                <div className="col-span-2 sm:col-span-2">
                                                    <span className="text-slate-500 block text-[10px] uppercase font-bold">Teams</span>
                                                    <span className="text-indigo-600 dark:text-indigo-300 font-semibold truncate block">{playerProfileData.personal_info?.teams || 'N/A'}</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Bio summary */}
                                    {playerProfileData.bio && (
                                        <div className="p-3.5 rounded-2xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5 text-xs text-slate-700 dark:text-slate-300 leading-relaxed">
                                            {playerProfileData.bio}
                                        </div>
                                    )}

                                    {/* Active & Scheduled Matches for this Player */}
                                    {(() => {
                                        const pMatches = (playerProfileData.active_matches && playerProfileData.active_matches.length > 0)
                                            ? playerProfileData.active_matches
                                            : getMatchesForPlayer(selectedPlayer);
                                        if (pMatches.length === 0) return null;
                                        return (
                                            <div className="space-y-3 p-4 rounded-2xl bg-indigo-50/70 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-500/30">
                                                <div className="flex items-center justify-between">
                                                    <h4 className="text-xs font-black text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                                                        <Radio className="w-3.5 h-3.5 text-rose-500 animate-pulse" /> Active & Scheduled Matches ({pMatches.length})
                                                    </h4>
                                                    <span className="text-[10px] text-indigo-600 dark:text-indigo-300 font-bold">Matches featuring {selectedPlayer.country}</span>
                                                </div>
                                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                                    {pMatches.map((pm) => {
                                                        const isLive = pm.status === 'live' || (Array.isArray(pm.score) && pm.score.length > 0);
                                                        const scores = pm.score || [];
                                                        return (
                                                            <div
                                                                key={pm.id}
                                                                className="p-3.5 rounded-xl bg-white dark:bg-slate-950/80 border border-slate-200 dark:border-white/10 hover:border-indigo-500/50 transition flex flex-col justify-between gap-3 shadow-sm dark:shadow-md"
                                                            >
                                                                <div>
                                                                    <div className="flex items-center justify-between gap-2 mb-1.5">
                                                                        <span className="text-[9px] font-black uppercase px-2 py-0.5 rounded bg-indigo-50 dark:bg-white/10 text-indigo-700 dark:text-indigo-300">
                                                                            {pm.matchType || 'Match'}
                                                                        </span>
                                                                        <span className={`text-[9px] font-black px-2 py-0.5 rounded-full ${
                                                                            isLive ? 'bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 animate-pulse' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-400'
                                                                        }`}>
                                                                            {pm.status_text || pm.status || 'Scheduled'}
                                                                        </span>
                                                                    </div>
                                                                    <h5 className="text-xs font-black text-slate-900 dark:text-white line-clamp-1">{pm.name}</h5>
                                                                    <p className="text-[10px] text-slate-500 dark:text-slate-400 line-clamp-1 mt-0.5">{pm.series || pm.venue}</p>

                                                                    {scores.length > 0 && (
                                                                        <div className="mt-2 pt-2 border-t border-slate-100 dark:border-white/5 space-y-1">
                                                                            {scores.map((sc, sIdx) => (
                                                                                <div key={sIdx} className="flex justify-between items-center text-[11px]">
                                                                                    <span className="text-slate-600 dark:text-slate-300 font-medium truncate">{sc.batting_team || sc.inning || `Team ${sIdx + 1}`}</span>
                                                                                    <span className="font-black text-slate-900 dark:text-white font-mono">{sc.display_score || `${sc.runs ?? sc.r ?? 0}/${sc.wickets ?? sc.w ?? 0}`}</span>
                                                                                </div>
                                                                            ))}
                                                                        </div>
                                                                    )}
                                                                </div>

                                                                <a
                                                                    href={`/live-scores/${pm.id}?tab=scorecard`}
                                                                    className="w-full py-2 px-3 bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-500 hover:to-blue-500 text-white rounded-xl text-center text-xs font-bold transition flex items-center justify-center gap-1 shadow-md shadow-indigo-600/20"
                                                                >
                                                                    <span>Open Match Scorecard & Live Score →</span>
                                                                </a>
                                                            </div>
                                                        );
                                                    })}
                                                </div>
                                            </div>
                                        );
                                    })()}

                                    {/* Batting Career Records Table */}
                                    {playerProfileData.batting_career?.stats?.length > 0 && (
                                        <div className="space-y-2">
                                            <div className="flex items-center justify-between">
                                                <h4 className="text-xs font-black text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                                                    <TrendingUp className="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400" /> Batting Career Records
                                                </h4>
                                            </div>
                                            <div className="overflow-x-auto rounded-2xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-slate-950/60">
                                                <table className="w-full text-left text-xs whitespace-nowrap">
                                                    <thead>
                                                        <tr className="border-b border-slate-200 dark:border-white/10 bg-slate-100 dark:bg-white/5 text-slate-600 dark:text-slate-400 font-black text-[10px] uppercase">
                                                            <th className="px-3 py-2.5">Format</th>
                                                            <th className="px-3 py-2.5 text-right">Mat</th>
                                                            <th className="px-3 py-2.5 text-right">Inns</th>
                                                            <th className="px-3 py-2.5 text-right font-black text-indigo-600 dark:text-indigo-400">Runs</th>
                                                            <th className="px-3 py-2.5 text-right">HS</th>
                                                            <th className="px-3 py-2.5 text-right text-emerald-600 dark:text-emerald-400">Avg</th>
                                                            <th className="px-3 py-2.5 text-right text-sky-600 dark:text-sky-400">SR</th>
                                                            <th className="px-3 py-2.5 text-right text-amber-600 dark:text-amber-400">100s</th>
                                                            <th className="px-3 py-2.5 text-right text-blue-600 dark:text-blue-300">50s</th>
                                                            <th className="px-3 py-2.5 text-right">4s</th>
                                                            <th className="px-3 py-2.5 text-right">6s</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-slate-200 dark:divide-white/5 font-medium">
                                                        {playerProfileData.batting_career.stats.map((row, idx) => {
                                                            const fmt = row.format || row.label || `Format ${idx + 1}`;
                                                            const mat = row.matches ?? (row.values ? row.values[0] : '-');
                                                            const inns = row.innings ?? (row.values ? row.values[1] : '-');
                                                            const runs = row.runs ?? (row.values ? row.values[2] : 0);
                                                            const hs = row.highest_score ?? (row.values ? row.values[3] : '-');
                                                            const avg = row.average ?? (row.values ? row.values[4] : '-');
                                                            const sr = row.strike_rate ?? (row.values ? row.values[5] : '-');
                                                            const hundreds = row.hundreds ?? (row.values ? row.values[6] : 0);
                                                            const fifties = row.fifties ?? (row.values ? row.values[7] : 0);
                                                            const fours = row.fours ?? (row.values ? row.values[8] : '-');
                                                            const sixes = row.sixes ?? (row.values ? row.values[9] : '-');
                                                            return (
                                                                <tr key={idx} className="hover:bg-white dark:hover:bg-white/5 transition">
                                                                    <td className="px-3 py-2 font-black text-slate-900 dark:text-white">{fmt}</td>
                                                                    <td className="px-3 py-2 text-right text-slate-700 dark:text-slate-300 font-mono">{mat}</td>
                                                                    <td className="px-3 py-2 text-right text-slate-600 dark:text-slate-400 font-mono">{inns}</td>
                                                                    <td className="px-3 py-2 text-right font-black text-slate-900 dark:text-white font-mono">{runs}</td>
                                                                    <td className="px-3 py-2 text-right text-slate-700 dark:text-slate-300 font-mono">{hs}</td>
                                                                    <td className="px-3 py-2 text-right font-bold text-emerald-600 dark:text-emerald-400 font-mono">{avg}</td>
                                                                    <td className="px-3 py-2 text-right font-bold text-sky-600 dark:text-sky-400 font-mono">{sr}</td>
                                                                    <td className="px-3 py-2 text-right font-bold text-amber-600 dark:text-amber-400 font-mono">{hundreds}</td>
                                                                    <td className="px-3 py-2 text-right font-bold text-blue-600 dark:text-blue-300 font-mono">{fifties}</td>
                                                                    <td className="px-3 py-2 text-right text-slate-600 dark:text-slate-400 font-mono">{fours}</td>
                                                                    <td className="px-3 py-2 text-right text-slate-600 dark:text-slate-400 font-mono">{sixes}</td>
                                                                </tr>
                                                            );
                                                        })}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    )}

                                    {/* Bowling Career Records Table */}
                                    {playerProfileData.bowling_career?.stats?.length > 0 && (
                                        <div className="space-y-2">
                                            <div className="flex items-center justify-between">
                                                <h4 className="text-xs font-black text-slate-900 dark:text-white uppercase tracking-wider flex items-center gap-1.5">
                                                    <Flame className="w-3.5 h-3.5 text-rose-600 dark:text-rose-400" /> Bowling Career Records
                                                </h4>
                                            </div>
                                            <div className="overflow-x-auto rounded-2xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-slate-950/60">
                                                <table className="w-full text-left text-xs whitespace-nowrap">
                                                    <thead>
                                                        <tr className="border-b border-slate-200 dark:border-white/10 bg-slate-100 dark:bg-white/5 text-slate-600 dark:text-slate-400 font-black text-[10px] uppercase">
                                                            <th className="px-3 py-2.5">Format</th>
                                                            <th className="px-3 py-2.5 text-right">Mat</th>
                                                            <th className="px-3 py-2.5 text-right">Balls</th>
                                                            <th className="px-3 py-2.5 text-right">Runs</th>
                                                            <th className="px-3 py-2.5 text-right font-black text-rose-600 dark:text-rose-400">Wkts</th>
                                                            <th className="px-3 py-2.5 text-right text-amber-600 dark:text-amber-400">BBI</th>
                                                            <th className="px-3 py-2.5 text-right text-emerald-600 dark:text-emerald-400">Econ</th>
                                                            <th className="px-3 py-2.5 text-right text-sky-600 dark:text-sky-400">Avg</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-slate-200 dark:divide-white/5 font-medium">
                                                        {playerProfileData.bowling_career.stats.map((row, idx) => {
                                                            const fmt = row.format || row.label || `Format ${idx + 1}`;
                                                            const mat = row.matches ?? (row.values ? row.values[0] : '-');
                                                            const balls = row.balls ?? (row.values ? row.values[1] : '-');
                                                            const runs = row.runs ?? (row.values ? row.values[2] : '-');
                                                            const wkts = row.wickets ?? (row.values ? row.values[3] : 0);
                                                            const bbi = row.best_bowling ?? (row.values ? row.values[4] : '-');
                                                            const econ = row.economy ?? (row.values ? row.values[5] : '-');
                                                            const avg = row.average ?? (row.values ? row.values[6] : '-');
                                                            return (
                                                                <tr key={idx} className="hover:bg-white dark:hover:bg-white/5 transition">
                                                                    <td className="px-3 py-2 font-black text-slate-900 dark:text-white">{fmt}</td>
                                                                    <td className="px-3 py-2 text-right text-slate-700 dark:text-slate-300 font-mono">{mat}</td>
                                                                    <td className="px-3 py-2 text-right text-slate-600 dark:text-slate-400 font-mono">{balls}</td>
                                                                    <td className="px-3 py-2 text-right text-slate-600 dark:text-slate-400 font-mono">{runs}</td>
                                                                    <td className="px-3 py-2 text-right font-black text-rose-600 dark:text-rose-400 font-mono">{wkts}</td>
                                                                    <td className="px-3 py-2 text-right font-bold text-amber-600 dark:text-amber-400 font-mono">{bbi}</td>
                                                                    <td className="px-3 py-2 text-right font-bold text-emerald-600 dark:text-emerald-400 font-mono">{econ}</td>
                                                                    <td className="px-3 py-2 text-right font-bold text-sky-600 dark:text-sky-400 font-mono">{avg}</td>
                                                                </tr>
                                                            );
                                                        })}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    )}
                                </>
                            ) : (
                                <div className="py-12 text-center text-xs text-slate-500 dark:text-slate-400">
                                    Player records could not be loaded. Please try again.
                                </div>
                            )}
                        </div>

                        {/* Modal Footer */}
                        <div className="p-4 bg-slate-50 dark:bg-slate-950/80 border-t border-slate-200 dark:border-white/10 flex items-center justify-between">
                            <span className="text-[11px] text-slate-500 dark:text-slate-400 font-medium">
                                Source: Verified International & Domestic Records
                            </span>
                            <button
                                onClick={() => {
                                    setSelectedPlayer(null);
                                    setPlayerProfileData(null);
                                }}
                                className="px-5 py-2 bg-slate-200 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white rounded-xl text-xs font-bold transition"
                            >
                                Close
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Cricbuzz-Style Points Table Modal */}
            {pointsTableModal && (() => {
                const isLiveFeed = Boolean(fetchedPointsTable?.groups && fetchedPointsTable.groups.length > 0);
                const allGroups = isLiveFeed
                    ? fetchedPointsTable.groups
                    : (activePointsTable?.groups && activePointsTable.groups.length > 0 ? activePointsTable.groups : null);

                const hasMultipleGroups = Boolean(allGroups && allGroups.length > 1);
                const currentGroup = allGroups ? (allGroups[selectedGroupTab] || allGroups[0]) : null;
                const standings = currentGroup
                    ? (currentGroup.teams || currentGroup.standings || [])
                    : (activePointsTable?.standings || []);
                const titleText = (isLiveFeed && fetchedPointsTable.title) || pointsTableModal.seriesName;

                return (
                    <div className="fixed inset-0 z-50 overflow-y-auto bg-black/60 dark:bg-black/85 backdrop-blur-md flex items-center justify-center p-3 sm:p-5">
                        <div className="bg-white dark:bg-[#0f172a] border border-slate-200 dark:border-white/10 rounded-3xl shadow-2xl max-w-4xl w-full max-h-[92vh] flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                            {/* Modal Header */}
                            <div className="p-4 sm:p-5 border-b border-slate-200 dark:border-white/10 flex items-center justify-between bg-slate-50 dark:bg-slate-950/80">
                                <div className="flex items-center gap-3 min-w-0">
                                    <div className="w-10 h-10 rounded-2xl bg-amber-500/15 dark:bg-amber-500/20 border border-amber-500/30 flex items-center justify-center text-amber-600 dark:text-amber-400 shrink-0 shadow-xs">
                                        <Trophy className="w-5 h-5" />
                                    </div>
                                    <div className="min-w-0">
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <span className="text-[10px] font-black uppercase text-amber-600 dark:text-amber-400 tracking-wider">
                                                {isLiveFeed ? 'Official Tournament Standings' : 'Tournament Standings'}
                                            </span>
                                            {currentGroup?.groupName && (
                                                <span className="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded bg-amber-500/15 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-500/30">
                                                    {currentGroup.groupName}
                                                </span>
                                            )}
                                            {isLiveFeed ? (
                                                <span className="text-[10px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 flex items-center gap-1">
                                                    <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 dark:bg-emerald-400 animate-pulse"></span>
                                                    Live Feed
                                                </span>
                                            ) : loadingPointsTable ? (
                                                <span className="text-[10px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded bg-indigo-500/15 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 flex items-center gap-1">
                                                    <span className="w-1.5 h-1.5 rounded-full bg-indigo-500 dark:bg-indigo-400 animate-pulse"></span>
                                                    Fetching Live...
                                                </span>
                                            ) : null}
                                        </div>
                                        <h3 className="font-black text-slate-900 dark:text-white text-base sm:text-lg leading-tight mt-0.5 truncate" title={titleText}>
                                            {titleText}
                                        </h3>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setPointsTableModal(null)}
                                    className="p-2 rounded-xl text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 transition"
                                    title="Close"
                                >
                                    <X className="w-5 h-5" />
                                </button>
                            </div>

                            {/* Modal Body */}
                            <div className="p-4 sm:p-6 overflow-y-auto space-y-5">
                                {loadingPointsTable && !isLiveFeed && (!standings || standings.length === 0) ? (
                                    <div className="py-10">
                                        <CricketLoader
                                            label="Fetching Live Points Table"
                                            sublabel={`Connecting to official tournament standings for ${titleText}...`}
                                        />
                                    </div>
                                ) : (!standings || standings.length === 0) ? (
                                    <div className="py-12 text-center space-y-3 px-4 bg-slate-50 dark:bg-slate-900/50 rounded-2xl border border-slate-200 dark:border-white/5">
                                        <div className="w-12 h-12 rounded-2xl bg-amber-100 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center mx-auto border border-amber-200 dark:border-amber-500/20">
                                            <Trophy className="w-6 h-6" />
                                        </div>
                                        <h4 className="text-base font-extrabold text-slate-900 dark:text-white">Points Table in Progress</h4>
                                        <p className="text-xs text-slate-600 dark:text-slate-400 max-w-md mx-auto leading-relaxed">
                                            Standings for {titleText} are being compiled as matches conclude. You can filter and view all matches in this series below.
                                        </p>
                                    </div>
                                ) : (
                                    <>
                                        {/* Group / Pool Switcher Tabs */}
                                        {hasMultipleGroups && (
                                            <div className="flex items-center gap-2 overflow-x-auto pb-1.5 scrollbar-thin">
                                                {allGroups.map((grp, gIdx) => (
                                                    <button
                                                        key={gIdx}
                                                        type="button"
                                                        onClick={() => setSelectedGroupTab(gIdx)}
                                                        className={`px-3.5 py-2 rounded-xl text-xs font-black transition whitespace-nowrap border shrink-0 flex items-center gap-2 ${
                                                            selectedGroupTab === gIdx
                                                                ? 'bg-amber-50 dark:bg-amber-500/25 text-amber-700 dark:text-amber-300 border-amber-300 dark:border-amber-500/50 shadow-sm dark:shadow-md shadow-amber-500/10'
                                                                : 'bg-slate-100 dark:bg-white/5 text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white border-slate-200 dark:border-white/10'
                                                        }`}
                                                    >
                                                        <span className={`w-2 h-2 rounded-full ${selectedGroupTab === gIdx ? 'bg-amber-500 dark:bg-amber-400' : 'bg-slate-400 dark:bg-slate-500'}`}></span>
                                                        <span>{grp.groupName}</span>
                                                        <span className="text-[10px] px-1.5 py-0.5 rounded-md bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300 font-mono">
                                                            {grp.teams?.length || 0}
                                                        </span>
                                                    </button>
                                                ))}
                                            </div>
                                        )}

                                        {/* Standings Table */}
                                        <div className="bg-white dark:bg-slate-950/80 border border-slate-200 dark:border-white/5 rounded-2xl overflow-hidden shadow-sm dark:shadow-xl">
                                            <div className="overflow-x-auto scrollbar-thin">
                                                <table className="w-full text-left border-collapse min-w-[560px]">
                                                    <thead>
                                                        <tr className="border-b border-slate-200 dark:border-white/10 bg-slate-100 dark:bg-slate-900/90 text-[11px] font-black uppercase tracking-wider text-slate-600 dark:text-slate-400">
                                                            <th className="py-3 px-3 text-center w-12">Pos</th>
                                                            <th className="py-3 px-3">Team</th>
                                                            <th className="py-3 px-2 text-center w-12" title="Matches Played">P</th>
                                                            <th className="py-3 px-2 text-center w-12" title="Won">W</th>
                                                            <th className="py-3 px-2 text-center w-12" title="Lost">L</th>
                                                            <th className="py-3 px-2 text-center w-14" title="Tied / No Result">NR</th>
                                                            <th className="py-3 px-3 text-center w-16 text-slate-900 dark:text-white" title="Points">PTS</th>
                                                            <th className="py-3 px-3 text-center w-20" title="Net Run Rate">NRR</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-slate-100 dark:divide-white/5 text-xs">
                                                        {standings.map((team, idx) => {
                                                            const isQualifiedSpot = idx < 2;
                                                            const posNum = team.pos || (idx + 1);
                                                            const nrrStr = String(team.nrr ?? '0.000');
                                                            const isPositiveNRR = nrrStr.startsWith('+') || parseFloat(nrrStr) > 0;
                                                            const isNegativeNRR = nrrStr.startsWith('-') || parseFloat(nrrStr) < 0;
                                                            const teamName = team.team || team.name || 'Team';
                                                            const teamCode = getTeamCode(teamName);

                                                            return (
                                                                <tr
                                                                    key={team.team || team.code || idx}
                                                                    className={`hover:bg-slate-50 dark:hover:bg-white/5 transition-colors ${
                                                                        isQualifiedSpot ? 'bg-indigo-50/50 dark:bg-indigo-950/15' : ''
                                                                    }`}
                                                                >
                                                                    <td className="py-3.5 px-3 text-center">
                                                                        <span className={`inline-flex items-center justify-center w-6 h-6 rounded-lg text-xs font-black ${
                                                                            idx === 0
                                                                                ? 'bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-300 dark:border-amber-500/40'
                                                                                : isQualifiedSpot
                                                                                    ? 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-500/40'
                                                                                    : 'text-slate-600 dark:text-slate-400 bg-slate-100 dark:bg-white/5'
                                                                        }`}>
                                                                            {posNum}
                                                                        </span>
                                                                    </td>
                                                                    <td className="py-3.5 px-3">
                                                                        <div className="flex items-center gap-2.5 min-w-0">
                                                                            <div className="w-7 h-7 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-white/10 flex items-center justify-center shrink-0 shadow-xs">
                                                                                <span className="text-[10px] font-black text-indigo-600 dark:text-indigo-300 uppercase leading-none">
                                                                                    {teamCode.slice(0, 3)}
                                                                                </span>
                                                                            </div>
                                                                            <div className="min-w-0">
                                                                                <span className="font-extrabold text-slate-900 dark:text-white text-sm block truncate" title={teamName}>
                                                                                    {teamName}
                                                                                </span>
                                                                            </div>
                                                                        </div>
                                                                    </td>
                                                                    <td className="py-3.5 px-2 text-center font-bold text-slate-700 dark:text-slate-200">{team.p ?? team.played ?? 0}</td>
                                                                    <td className="py-3.5 px-2 text-center font-bold text-emerald-600 dark:text-emerald-400">{team.w ?? team.won ?? 0}</td>
                                                                    <td className="py-3.5 px-2 text-center font-bold text-rose-600 dark:text-rose-400">{team.l ?? team.lost ?? 0}</td>
                                                                    <td className="py-3.5 px-2 text-center font-medium text-slate-500 dark:text-slate-400">{team.nr ?? (team.tied + team.nr) ?? 0}</td>
                                                                    <td className="py-3.5 px-3 text-center">
                                                                        <span className="inline-block px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-500/20 border border-indigo-200 dark:border-indigo-500/30 text-indigo-700 dark:text-white font-black font-mono text-sm shadow-xs">
                                                                            {team.pts ?? team.points ?? 0}
                                                                        </span>
                                                                    </td>
                                                                    <td className={`py-3.5 px-3 text-center font-mono font-bold text-xs ${
                                                                        isPositiveNRR ? 'text-emerald-600 dark:text-emerald-400' : isNegativeNRR ? 'text-rose-600 dark:text-rose-400' : 'text-slate-500 dark:text-slate-400'
                                                                    }`}>
                                                                        {nrrStr}
                                                                    </td>
                                                                </tr>
                                                            );
                                                        })}
                                                    </tbody>
                                                </table>
                                            </div>
                                            <div className="p-3 bg-slate-50 dark:bg-slate-900/60 border-t border-slate-200 dark:border-white/5 flex items-center justify-between text-[11px] text-slate-600 dark:text-slate-400">
                                                <span className="flex items-center gap-1.5">
                                                    <span className="w-2.5 h-2.5 rounded-sm bg-emerald-500/40 border border-emerald-500 dark:border-emerald-400"></span>
                                                    Top 2 Qualification Zone
                                                </span>
                                                <span>Win = 2 pts, NR/Tie = 1 pt</span>
                                            </div>
                                        </div>
                                    </>
                                )}
                            </div>

                            {/* Modal Footer */}
                            <div className="p-4 sm:p-5 border-t border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-slate-950/80 flex items-center justify-between gap-3">
                                <button
                                    type="button"
                                    onClick={() => {
                                        handleSeriesSelect(pointsTableModal.seriesName);
                                        setPointsTableModal(null);
                                    }}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-600/30 dark:hover:bg-indigo-600/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/40 rounded-xl text-xs font-extrabold transition"
                                >
                                    <Filter className="w-3.5 h-3.5" />
                                    <span>Filter Main List by this Series</span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => setPointsTableModal(null)}
                                    className="px-5 py-2 bg-slate-200 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white rounded-xl text-xs font-bold transition"
                                >
                                    Close
                                </button>
                            </div>
                        </div>
                    </div>
                );
            })()}

            {/* Cricbuzz-Style Series Schedule & Upcoming Matches Modal */}
            {scheduleModal && (() => {
                const titleText = (fetchedSchedule?.title) || scheduleModal.seriesName || 'Series Schedule';
                const currentTabMatches = scheduleTab === 'upcoming' 
                    ? activeScheduleMatches.upcoming 
                    : scheduleTab === 'live' 
                        ? activeScheduleMatches.live 
                        : scheduleTab === 'completed' 
                            ? activeScheduleMatches.completed 
                            : activeScheduleMatches.all;

                return (
                    <div className="fixed inset-0 z-50 overflow-y-auto bg-black/60 dark:bg-black/85 backdrop-blur-md flex items-center justify-center p-3 sm:p-5">
                        <div className="bg-white dark:bg-[#0f172a] border border-slate-200 dark:border-white/10 rounded-3xl shadow-2xl max-w-4xl w-full max-h-[92vh] flex flex-col overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                            {/* Modal Header */}
                            <div className="p-4 sm:p-5 border-b border-slate-200 dark:border-white/10 flex items-center justify-between bg-slate-50 dark:bg-slate-950/80">
                                <div className="flex items-center gap-3 min-w-0">
                                    <div className="w-10 h-10 rounded-2xl bg-indigo-50 dark:bg-indigo-500/20 border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400 shrink-0 shadow-xs">
                                        <Calendar className="w-5 h-5" />
                                    </div>
                                    <div className="min-w-0">
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <span className="text-[10px] font-black uppercase text-indigo-600 dark:text-indigo-400 tracking-wider">
                                                Series Schedule & Fixtures
                                            </span>
                                            {fetchedSchedule ? (
                                                <span className="text-[10px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 flex items-center gap-1">
                                                    <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 dark:bg-emerald-400 animate-pulse"></span>
                                                    Live Feed
                                                </span>
                                            ) : loadingSchedule ? (
                                                <span className="text-[10px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded bg-indigo-500/15 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 flex items-center gap-1">
                                                    <span className="w-1.5 h-1.5 rounded-full bg-indigo-500 dark:bg-indigo-400 animate-pulse"></span>
                                                    Fetching Schedule...
                                                </span>
                                            ) : null}
                                        </div>
                                        <h3 className="font-black text-slate-900 dark:text-white text-base sm:text-lg leading-tight mt-0.5 truncate" title={titleText}>
                                            {titleText}
                                        </h3>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setScheduleModal(null)}
                                    className="p-2 rounded-xl text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 transition"
                                    title="Close"
                                >
                                    <X className="w-5 h-5" />
                                </button>
                            </div>

                            {/* Sub-Tabs: Upcoming, Live, Completed, All */}
                            <div className="px-4 sm:px-6 pt-3 pb-2 border-b border-slate-200 dark:border-white/5 bg-slate-50 dark:bg-slate-900/60 flex items-center gap-2 overflow-x-auto scrollbar-thin">
                                <button
                                    type="button"
                                    onClick={() => setScheduleTab('upcoming')}
                                    className={`px-3.5 py-2 rounded-xl text-xs font-black transition whitespace-nowrap border shrink-0 flex items-center gap-1.5 ${
                                        scheduleTab === 'upcoming'
                                            ? 'bg-indigo-600 text-white dark:bg-indigo-600/30 dark:text-indigo-300 border-indigo-500/50 shadow-sm dark:shadow-md shadow-indigo-500/10'
                                            : 'bg-white dark:bg-white/5 text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white border-slate-200 dark:border-white/10'
                                    }`}
                                >
                                    <Clock className="w-3.5 h-3.5" />
                                    <span>Upcoming</span>
                                    <span className={`text-[10px] px-1.5 py-0.2 rounded-md font-mono ${scheduleTab === 'upcoming' ? 'bg-white/20 text-white dark:text-indigo-200' : 'bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300'}`}>
                                        {activeScheduleMatches.upcoming.length}
                                    </span>
                                </button>

                                {activeScheduleMatches.live.length > 0 && (
                                    <button
                                        type="button"
                                        onClick={() => setScheduleTab('live')}
                                        className={`px-3.5 py-2 rounded-xl text-xs font-black transition whitespace-nowrap border shrink-0 flex items-center gap-1.5 ${
                                            scheduleTab === 'live'
                                                ? 'bg-rose-600 text-white dark:bg-rose-600/30 dark:text-rose-300 border-rose-500/50 shadow-sm dark:shadow-md shadow-rose-500/10'
                                                : 'bg-white dark:bg-white/5 text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white border-slate-200 dark:border-white/10'
                                        }`}
                                    >
                                        <span className="w-2 h-2 rounded-full bg-rose-500 animate-ping"></span>
                                        <span>Live Now</span>
                                        <span className={`text-[10px] px-1.5 py-0.2 rounded-md font-mono ${scheduleTab === 'live' ? 'bg-white/20 text-white' : 'bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300'}`}>
                                            {activeScheduleMatches.live.length}
                                        </span>
                                    </button>
                                )}

                                <button
                                    type="button"
                                    onClick={() => setScheduleTab('completed')}
                                    className={`px-3.5 py-2 rounded-xl text-xs font-black transition whitespace-nowrap border shrink-0 flex items-center gap-1.5 ${
                                        scheduleTab === 'completed'
                                            ? 'bg-emerald-600 text-white dark:bg-emerald-600/30 dark:text-emerald-300 border-emerald-500/50 shadow-sm dark:shadow-md shadow-emerald-500/10'
                                            : 'bg-white dark:bg-white/5 text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white border-slate-200 dark:border-white/10'
                                    }`}
                                >
                                    <Trophy className="w-3.5 h-3.5" />
                                    <span>Recent Results</span>
                                    <span className={`text-[10px] px-1.5 py-0.2 rounded-md font-mono ${scheduleTab === 'completed' ? 'bg-white/20 text-white' : 'bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300'}`}>
                                        {activeScheduleMatches.completed.length}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => setScheduleTab('all')}
                                    className={`px-3.5 py-2 rounded-xl text-xs font-black transition whitespace-nowrap border shrink-0 flex items-center gap-1.5 ${
                                        scheduleTab === 'all'
                                            ? 'bg-slate-900 text-white dark:bg-white/20 border-slate-900 dark:border-white/30 shadow-sm dark:shadow-md'
                                            : 'bg-white dark:bg-white/5 text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white border-slate-200 dark:border-white/10'
                                    }`}
                                >
                                    <span>All Matches</span>
                                    <span className={`text-[10px] px-1.5 py-0.2 rounded-md font-mono ${scheduleTab === 'all' ? 'bg-white/20 text-white' : 'bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300'}`}>
                                        {activeScheduleMatches.all.length}
                                    </span>
                                </button>
                            </div>

                            {/* Modal Body: Fixtures List */}
                            <div className="p-4 sm:p-6 overflow-y-auto space-y-3">
                                {loadingSchedule && (!currentTabMatches || currentTabMatches.length === 0) ? (
                                    <div className="py-10">
                                        <CricketLoader
                                            label="Fetching Tournament Schedule"
                                            sublabel={`Retrieving official fixture calendar for ${titleText}...`}
                                        />
                                    </div>
                                ) : (!currentTabMatches || currentTabMatches.length === 0) ? (
                                    <div className="py-12 text-center space-y-3 px-4 bg-slate-50 dark:bg-slate-900/50 rounded-2xl border border-slate-200 dark:border-white/5">
                                        <div className="w-12 h-12 rounded-2xl bg-indigo-100 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center mx-auto border border-indigo-200 dark:border-indigo-500/20">
                                            <Calendar className="w-6 h-6" />
                                        </div>
                                        <h4 className="text-base font-extrabold text-slate-900 dark:text-white">No {scheduleTab === 'upcoming' ? 'Upcoming' : scheduleTab === 'live' ? 'Live' : 'Completed'} Fixtures Found</h4>
                                        <p className="text-xs text-slate-600 dark:text-slate-400 max-w-md mx-auto leading-relaxed">
                                            No matches currently listed under this tab for {titleText}. Switch to another tab to view other fixtures.
                                        </p>
                                    </div>
                                ) : (
                                    currentTabMatches.map((m, idx) => {
                                        const teams = parseMatchTeams(m);
                                        const t1 = m.team1?.name || teams[0];
                                        const t2 = m.team2?.name || teams[1];
                                        const t1Code = m.team1?.short_name || getTeamCode(t1);
                                        const t2Code = m.team2?.short_name || getTeamCode(t2);
                                        const isLive = m.status === 'live';
                                        const isCompleted = m.status === 'completed';
                                        const targetMatchUrl = m.is_local ? `/matches/${m.id}` : `/live-scores/${m.id}`;

                                        return (
                                            <div
                                                key={m.id || idx}
                                                className="bg-white hover:bg-slate-50 dark:bg-slate-900/70 dark:hover:bg-slate-900 border border-slate-200 dark:border-white/5 hover:border-indigo-400 dark:hover:border-indigo-500/30 rounded-2xl p-4 sm:p-5 transition-all duration-150 space-y-3 shadow-xs"
                                            >
                                                {/* Card Header: Date, Format, Status Badge */}
                                                <div className="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400 gap-2 flex-wrap">
                                                    <div className="flex items-center gap-2">
                                                        <span className="flex items-center gap-1 font-bold text-slate-700 dark:text-slate-300">
                                                            <Calendar className="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400" />
                                                            {formatScheduleDate(m)}
                                                        </span>
                                                        {(m.matchDesc || m.matchFormat) && (
                                                            <span className="text-[10px] font-black uppercase px-2 py-0.5 rounded bg-slate-100 dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10">
                                                                {[m.matchDesc, m.matchFormat].filter(Boolean).join(' • ')}
                                                            </span>
                                                        )}
                                                    </div>

                                                    <div>
                                                        {isLive ? (
                                                            <span className="inline-flex items-center gap-1 text-[10px] font-black uppercase px-2 py-0.5 rounded-full bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/40">
                                                                <span className="w-1.5 h-1.5 rounded-full bg-rose-500 dark:bg-rose-400 animate-ping"></span>
                                                                LIVE
                                                            </span>
                                                        ) : isCompleted ? (
                                                            <span className="text-[10px] font-black uppercase px-2 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/40">
                                                                COMPLETED
                                                            </span>
                                                        ) : (
                                                            <span className="text-[10px] font-black uppercase px-2 py-0.5 rounded-full bg-sky-100 dark:bg-sky-500/20 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-500/40">
                                                                UPCOMING
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>

                                                {/* Teams and Scores */}
                                                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-1">
                                                    <div className="space-y-2 min-w-0">
                                                        {/* Team 1 */}
                                                        <div className="flex items-center gap-2.5">
                                                            <span className="w-7 h-7 rounded-lg bg-indigo-50 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 font-black text-[11px] flex items-center justify-center shrink-0 border border-indigo-200 dark:border-indigo-500/30">
                                                                {t1Code.substring(0, 3)}
                                                            </span>
                                                            <span className="font-bold text-slate-900 dark:text-white text-sm truncate">{t1}</span>
                                                            {m.score && m.score[0] && (
                                                                <span className="font-mono font-black text-slate-800 dark:text-slate-200 text-xs ml-auto sm:ml-2">
                                                                    {m.score[0].display_score ? normalizeScoreString(m.score[0].display_score).replace(/\s*\([\d.]+\s*(?:ov(?:ers?)?)?\)/gi, '').trim() : `${m.score[0].runs}/${m.score[0].wickets}`}
                                                                    {formatCricketOvers(m.score[0].overs) && <span className="text-slate-500 dark:text-slate-400 text-[10px] ml-1">({formatCricketOvers(m.score[0].overs)} ov)</span>}
                                                                </span>
                                                            )}
                                                        </div>

                                                        {/* Team 2 */}
                                                        <div className="flex items-center gap-2.5">
                                                            <span className="w-7 h-7 rounded-lg bg-sky-50 dark:bg-sky-500/20 text-sky-700 dark:text-sky-300 font-black text-[11px] flex items-center justify-center shrink-0 border border-sky-200 dark:border-sky-500/30">
                                                                {t2Code.substring(0, 3)}
                                                            </span>
                                                            <span className="font-bold text-slate-900 dark:text-white text-sm truncate">{t2}</span>
                                                            {m.score && m.score[1] && (
                                                                <span className="font-mono font-black text-slate-800 dark:text-slate-200 text-xs ml-auto sm:ml-2">
                                                                    {m.score[1].display_score ? normalizeScoreString(m.score[1].display_score).replace(/\s*\([\d.]+\s*(?:ov(?:ers?)?)?\)/gi, '').trim() : `${m.score[1].runs}/${m.score[1].wickets}`}
                                                                    {formatCricketOvers(m.score[1].overs) && <span className="text-slate-500 dark:text-slate-400 text-[10px] ml-1">({formatCricketOvers(m.score[1].overs)} ov)</span>}
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>

                                                    {/* Match Center / Scorecard Button */}
                                                    <div className="sm:self-center shrink-0 pt-2 sm:pt-0">
                                                        <a
                                                            href={targetMatchUrl}
                                                            className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-600/30 dark:hover:bg-indigo-600/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/40 text-xs font-bold transition w-full sm:w-auto justify-center"
                                                        >
                                                            <span>{isCompleted ? 'Scorecard' : isLive ? 'Live Center' : 'Match Info'}</span>
                                                            <ChevronRight className="w-3.5 h-3.5" />
                                                        </a>
                                                    </div>
                                                </div>

                                                {/* Status text & Venue */}
                                                <div className="pt-2 border-t border-slate-100 dark:border-white/5 flex flex-col sm:flex-row sm:items-center sm:justify-between text-xs gap-1.5">
                                                    {m.status_text && (
                                                        <span className="font-semibold text-amber-600 dark:text-amber-300/90 text-xs line-clamp-1">
                                                            {m.status_text}
                                                        </span>
                                                    )}
                                                    {m.venue && (
                                                        <span className="flex items-center gap-1 text-slate-500 dark:text-slate-400 text-[11px] sm:ml-auto">
                                                            <MapPin className="w-3 h-3 text-slate-400 dark:text-slate-500 shrink-0" />
                                                            <span className="truncate max-w-xs">{m.venue}</span>
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })
                                )}
                            </div>

                            {/* Modal Footer */}
                            <div className="p-4 sm:p-5 border-t border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-slate-950/80 flex items-center justify-between gap-3">
                                <button
                                    type="button"
                                    onClick={() => {
                                        handleSeriesSelect(scheduleModal.seriesName);
                                        setScheduleModal(null);
                                    }}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-600/30 dark:hover:bg-indigo-600/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/40 rounded-xl text-xs font-extrabold transition"
                                >
                                    <Filter className="w-3.5 h-3.5" />
                                    <span>Filter Main List by this Series</span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => setScheduleModal(null)}
                                    className="px-5 py-2 bg-slate-200 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white rounded-xl text-xs font-bold transition"
                                >
                                    Close
                                </button>
                            </div>
                        </div>
                    </div>
                );
            })()}

            {/* Mobile Sticky Bottom Sponsor Banner */}
            <AdSlot type="sticky-bottom" slotId="livescores-sticky" />
        </div>
    );
}

// ==================== CRICBUZZ-STYLE MATCH CARD HELPERS ====================
export function formatCricketOvers(overs, allowZero = false) {
    if (overs === undefined || overs === null || overs === '') return allowZero ? '0' : '';
    const str = String(overs).trim();
    if (!str || str === '0' || str === '0.0') return allowZero ? '0' : '';
    if (str.includes('.')) {
        const parts = str.split('.');
        let ov = parseInt(parts[0], 10);
        if (isNaN(ov)) ov = 0;
        let balls = parseInt(parts[1], 10);
        if (isNaN(balls)) balls = 0;
        if (balls >= 6) {
            ov += Math.floor(balls / 6);
            const rem = balls % 6;
            return rem > 0 ? `${ov}.${rem}` : String(ov);
        }
        if (balls === 0) {
            return String(ov);
        }
        return `${ov}.${balls}`;
    }
    return str;
}

export function normalizeScoreString(scoreStr) {
    if (!scoreStr) return scoreStr;
    return String(scoreStr).replace(/\((\d+)\.(\d+)(\s*(?:ov(?:ers?)?)?)\)/gi, (match, ov, balls, suffix) => {
        let o = parseInt(ov, 10) || 0;
        let b = parseInt(balls, 10) || 0;
        if (b >= 6) {
            o += Math.floor(b / 6);
            b = b % 6;
        }
        const oStr = b > 0 ? `${o}.${b}` : `${o}`;
        return `(${oStr}${suffix || ''})`;
    });
}

export function parseOversToDecimal(overs) {
    if (!overs) return 0;
    const str = String(overs).trim();
    if (str.includes('.')) {
        const [ovStr, ballsStr] = str.split('.');
        const ov = parseInt(ovStr, 10) || 0;
        const balls = parseInt(ballsStr, 10) || 0;
        return ov + (balls / 6);
    }
    return parseFloat(str) || 0;
}

function parseMatchTeams(match) {
    let t1 = '';
    let t2 = '';
    if (Array.isArray(match.teams) && match.teams.length >= 2) {
        t1 = String(match.teams[0] || '').trim();
        t2 = String(match.teams[1] || '').trim();
    }
    if (!t1 || !t2) {
        const rawName = (match.name || '').split(',')[0];
        const parts = rawName.split(/\s+(?:vs\.?|v\.?)\s+/i);
        if (parts.length >= 2) {
            t1 = t1 || parts[0].trim();
            t2 = t2 || parts[1].trim();
        }
    }
    return [t1 || 'Team 1', t2 || 'Team 2'];
}

function getTeamCode(teamName) {
    if (!teamName) return 'TBA';
    const cleaned = teamName.replace(/\b(cricket|team|club|eleven|xi)\b/gi, '').trim();
    const known = {
        'hyderabad': 'HYD', 'mumbai': 'MUM', 'delhi': 'DEL', 'karnataka': 'KAR',
        'tamil nadu': 'TN', 'bengal': 'BEN', 'punjab': 'PUN', 'baroda': 'BDA',
        'vidarbha': 'VID', 'saurashtra': 'SAU', 'uttar pradesh': 'UP', 'rajasthan': 'RAJ',
        'gujarat': 'GUJ', 'madhya pradesh': 'MP', 'andhra': 'AND', 'kerala': 'KER',
        'india': 'IND', 'australia': 'AUS', 'england': 'ENG', 'pakistan': 'PAK',
        'south africa': 'SA', 'new zealand': 'NZ', 'sri lanka': 'SL', 'west indies': 'WI',
        'bangladesh': 'BAN', 'afghanistan': 'AFG', 'ireland': 'IRE', 'zimbabwe': 'ZIM',
        'mumbai indians': 'MI', 'chennai super kings': 'CSK', 'royal challengers bangalore': 'RCB',
        'royal challengers bengaluru': 'RCB', 'kolkata knight riders': 'KKR', 'delhi capitals': 'DC',
        'punjab kings': 'PBKS', 'rajasthan royals': 'RR', 'sunrisers hyderabad': 'SRH',
        'lucknow super giants': 'LSG', 'gujarat titans': 'GT'
    };
    const lower = cleaned.toLowerCase();
    if (known[lower]) return known[lower];

    const words = cleaned.split(/[\s-]+/).filter(Boolean);
    if (words.length >= 2 && words.length <= 4) {
        return words.map(w => w[0]).join('').toUpperCase();
    }
    if (cleaned.length <= 4) return cleaned.toUpperCase();
    return cleaned.slice(0, 3).toUpperCase();
}

function getScoresForTeams(match, team1, team2, isFinished) {
    const scores = Array.isArray(match.score) ? match.score : [];
    if (scores.length === 0) return { team1Score: null, team2Score: null };

    const t1Clean = (team1 || '').toLowerCase().replace(/[^a-z0-9]/g, '');
    const t2Clean = (team2 || '').toLowerCase().replace(/[^a-z0-9]/g, '');
    const t1Code = getTeamCode(team1).toLowerCase();
    const t2Code = getTeamCode(team2).toLowerCase();

    const t1Innings = [];
    const t2Innings = [];

    const seenSingleByInn = {};
    scores.forEach((inn) => {
        const r = String(inn.batting_team || inn.inning || inn.team || '').toLowerCase();
        if (!r || r.includes(',')) return;
        const mInn = r.match(/innings?\s*(\d+)/i);
        const innNum = mInn ? mInn[1] : '1';
        const clean = r.replace(/innings?\s*\d*/gi, '').replace(/[^a-z0-9]/g, '');
        if (clean) {
            seenSingleByInn[innNum] = seenSingleByInn[innNum] || [];
            seenSingleByInn[innNum].push(clean);
        }
    });

    scores.forEach((inn, idx) => {
        let rawBat = (inn.batting_team || inn.inning || inn.team || '').toLowerCase();
        // Handle CricAPI "Team1,Team2 Inning 1" format by eliminating the team that already batted that inning number
        if (rawBat.includes(',')) {
            const mInn = rawBat.match(/innings?\s*(\d+)/i);
            const innNum = mInn ? mInn[1] : '1';
            const parts = rawBat.replace(/innings?\s*\d*/gi, '').split(',').map(p => p.trim()).filter(Boolean);
            const seen = seenSingleByInn[innNum] || [];
            const unseen = parts.find(p => {
                const pc = p.replace(/[^a-z0-9]/g, '');
                return pc && !seen.some(s => pc === s || pc.includes(s) || s.includes(pc));
            });
            if (unseen) {
                rawBat = unseen;
            } else if (parts.length > 0) {
                rawBat = parts[parts.length - 1];
            }
        }
        const cleanBat = rawBat.replace(/innings?\s*\d*/gi, '').replace(/[^a-z0-9]/g, '');

        let assigned = 0;
        if (cleanBat) {
            const match1 = t1Clean && (cleanBat === t1Clean || cleanBat.includes(t1Clean) || t1Clean.includes(cleanBat));
            const match2 = t2Clean && (cleanBat === t2Clean || cleanBat.includes(t2Clean) || t2Clean.includes(cleanBat));
            if (match1 && !match2) assigned = 1;
            else if (match2 && !match1) assigned = 2;
            else if (match1 && match2) assigned = (t2Clean.length >= t1Clean.length) ? 2 : 1;
            else if (cleanBat.includes(t1Code)) assigned = 1;
            else if (cleanBat.includes(t2Code)) assigned = 2;
        }

        if (!assigned) {
            assigned = (idx % 2 === 0) ? 1 : 2;
        }

        if (assigned === 1) t1Innings.push(inn);
        else t2Innings.push(inn);
    });

    const formatInnings = (inns) => {
        if (!inns || inns.length === 0) return null;
        const formatted = inns.map((inn, idx) => {
            const runs = inn.runs ?? inn.r ?? 0;
            let wickets = inn.wickets ?? inn.w ?? 0;
            const rawOvers = inn.overs ?? inn.o;
            let overs = formatCricketOvers(rawOvers);

            // If team has not started batting yet in a live/unfinished match, don't show "0-0"
            if (!isFinished && runs === 0 && wickets === 0 && (!overs || overs === '0.0' || overs === '0')) {
                return null;
            }

            if (isFinished && wickets === 0 && (inn.display_score || '').includes('/10')) {
                wickets = 10;
            }

            let scStr = `${runs}-${wickets}`;
            if (inn.display_score) {
                if (!overs) {
                    const ovMatch = String(inn.display_score).match(/\(([\d.]+)\s*(?:ov(?:ers?)?)?\)/i);
                    if (ovMatch && ovMatch[1]) {
                        overs = formatCricketOvers(ovMatch[1]);
                    }
                }
                scStr = normalizeScoreString(inn.display_score)
                    .replace(/\//g, '-')
                    .replace(/\s*\([\d.]+\s*(?:ov(?:ers?)?)?\)/gi, '')
                    .trim();
            }

            const hasOvers = Boolean(overs);
            const isLast = idx === inns.length - 1;
            if (isLast && hasOvers) {
                return `${scStr} (${overs})`;
            }
            return scStr;
        }).filter(Boolean);

        return formatted.length > 0 ? formatted.join(' & ') : null;
    };

    return {
        team1Score: formatInnings(t1Innings),
        team2Score: formatInnings(t2Innings),
    };
}

// Priority ranker: Senior International (0) -> Women/Associate Int'l (1-2) -> Franchise T20 Leagues (3) -> Domestic (4-5)
export function getMatchPriority(match) {
    if (!match) return 4;
    if (match.is_local || String(match.id || '').startsWith('local_')) return 0;

    const name = String(match.name || match.title || '').toLowerCase();
    const series = String(match.series || match.series_name || '').toLowerCase();
    const teams = Array.isArray(match.teams) ? match.teams.join(' | ').toLowerCase() : '';
    const haystack = `${name} | ${series} | ${teams}`;

    const amateurMarkers = ['softball', 'tape ball', 'tennis ball', 'corporate', 'club cricket', 'district', 'inter-university'];
    if (amateurMarkers.some(k => haystack.includes(k))) return 5;

    const domesticMarkers = [
        'ranji trophy', 'vijay hazare', 'syed mushtaq ali', 'duleep trophy', 'irani cup', 'deodhar trophy',
        'csa four-day', 'sheffield shield', 'plunket shield', 'ford trophy', 'county championship',
        'one-day cup', 'metro bank', 'vitality blast', 'ck nayudu', 'cooch behar', 'senior women',
    ];
    if (domesticMarkers.some(k => haystack.includes(k))) return 4;

    const leagueMarkers = [
        'indian premier league', 'ipl', "women's premier league", 'wpl', 'big bash', 'bbl',
        'pakistan super league', 'psl', 'sa20', 'ilt20', 'caribbean premier league', 'cpl',
        'super smash', 'the hundred', 'major league cricket', 'mlc', 'bangladesh premier league', 'bpl',
        'lanka premier league', 'lpl',
    ];
    if (leagueMarkers.some(k => new RegExp(`\\b${k.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\b`, 'i').test(haystack))) {
        return 3;
    }

    const fullMembers = [
        'india', 'australia', 'england', 'south africa', 'new zealand', 'pakistan',
        'sri lanka', 'west indies', 'bangladesh', 'afghanistan', 'ireland', 'zimbabwe',
    ];
    let matchedFullMembers = 0;
    for (const c of fullMembers) {
        const re = new RegExp(`\\b${c}\\b`, 'i');
        if (re.test(name) || re.test(teams)) matchedFullMembers += 1;
    }

    const isWomenOrYouth = /\b(women|u19|u-19|under-19|emerging|a tour|india a|england lions)\b/i.test(haystack);
    const isIntlEvent = series.includes('tour of') || name.includes('tour of')
        || /\b(icc|world cup|champions trophy|world test championship|ashes|border-gavaskar|asia cup|tri-series|t20i|odi)\b/i.test(haystack);

    if (matchedFullMembers >= 2 && !isWomenOrYouth) return 0;
    if (matchedFullMembers >= 1 && isIntlEvent && !isWomenOrYouth) return 0;
    if (matchedFullMembers >= 2 || (isIntlEvent && !isWomenOrYouth)) return 1;
    if (isIntlEvent || isWomenOrYouth) return 2;

    return 4;
}

// Resolve true tournament/series name from match metadata, slug, or participating teams
export function resolveSeriesName(match) {
    if (!match) return 'Other Matches';
    const rawSeries = (match.series || match.series_name || '').trim();
    const rawLower = rawSeries.toLowerCase();
    const isGeneric = !rawSeries || [
        'other matches', 'other match', 'other series', 'other', 'domestic', 'domestic matches',
        'international', 'international matches', 'league', 'league matches',
        'women', "women's matches", 't20', 'odi', 'test', 'uncategorized'
    ].includes(rawLower);

    if (!isGeneric) {
        return rawSeries;
    }

    // 1. Try extracting from match title or name
    const title = match.title || match.name || '';
    if (title && (title.includes(' - ') || title.includes(', '))) {
        const parts = title.split(/ - |, /).map(p => p.trim()).filter(Boolean);
        for (let i = parts.length - 1; i >= 0; i--) {
            const p = parts[i];
            const pLower = p.toLowerCase();
            if (['trophy', 'cup', 'league', 'tour of', 'championship', 'shield', 'series', 't10', 'blast', 'bash', 'wtc', 'challenge'].some(w => pLower.includes(w))) {
                if (!/^\d+(?:st|nd|rd|th)?\s+match/i.test(pLower) && !/^(?:final|semi-final|quarter-final)/i.test(pLower)) {
                    return p;
                }
            }
        }
    }

    // 2. Try extracting from slug if present in href or match_url
    const href = match.href || match.match_url || '';
    if (href) {
        const vsMatch = href.match(/-vs-[a-z0-9]+-(.+)$/i);
        if (vsMatch && vsMatch[1]) {
            let rest = vsMatch[1]
                .replace(/^\d+(?:st|nd|rd|th)-match-/i, '')
                .replace(/^(?:plate|group-[a-z0-9]+|super-four|final|semi-final)-/i, '');
            const restLower = rest.toLowerCase();
            if (['trophy', 'cup', 'league', 'tour-of', 'championship', 'shield', 'series', 't10', 'blast', 'bash', 'wtc'].some(w => restLower.includes(w))) {
                let clean = rest.split('-').map(w => w.charAt(0).toUpperCase() + w.slice(1)).join(' ');
                clean = clean.replace(/\bU19\b/gi, 'U19').replace(/\bT20\b/gi, 'T20').replace(/\bT10\b/gi, 'T10').replace(/\bOdi\b/g, 'ODI');
                return clean;
            }
        }
    }

    // 3. Team-based tournament resolution
    const [t1, t2] = parseMatchTeams(match);
    const teamStr = `${t1} ${t2} ${(match.teams || []).join(' ')}`.toUpperCase();

    const wbblTeams = ['HHW', 'BHW', 'MRW', 'MSW', 'ASW', 'SSW', 'PSW', 'STW', 'HOBART HURRICANES', 'BRISBANE HEAT', 'MELBOURNE RENEGADES', 'MELBOURNE STARS', 'ADELAIDE STRIKERS', 'SYDNEY SIXERS', 'PERTH SCORCHERS', 'SYDNEY THUNDER'];
    if (wbblTeams.some(t => teamStr.includes(t))) {
        return "Women's Big Bash League 2026";
    }

    const plateTeams = ['AP', 'MAN', 'NAG', 'MEG', 'MIZ', 'SIK', 'ARUNACHAL', 'MANIPUR', 'NAGALAND', 'MEGHALAYA', 'MIZORAM', 'SIKKIM'];
    if (plateTeams.some(t => teamStr.includes(t))) {
        return "Syed Mushtaq Ali Trophy Plate 2026";
    }

    const eliteTeams = ['HYD', 'MUM', 'DEL', 'TN', 'KAR', 'BEN', 'BRD', 'SAU', 'PUN', 'UP', 'MP', 'GUJ', 'KER', 'HYDERABAD', 'MUMBAI', 'DELHI', 'TAMIL NADU', 'KARNATAKA', 'BENGAL', 'BARODA', 'SAURASHTRA'];
    if (eliteTeams.some(t => teamStr.includes(t))) {
        return "Syed Mushtaq Ali Trophy 2026";
    }

    const u19Teams = ['PU', 'IU', 'PAKISTAN U19', 'INDIA U19', 'BANGLADESH U19', 'SRI LANKA U19', 'AFGHANISTAN U19', 'NEPAL U19'];
    if (u19Teams.some(t => teamStr.includes(t))) {
        return "ACC Men's U19 Asia Cup 2026";
    }

    const t10Teams = ['NW', 'DG', 'BT', 'CB', 'DB', 'MA', 'NY', 'MORRISVILLE', 'SAMP ARMY', 'ABU DHABI', 'DECCAN', 'DELHI BULLS', 'BANGLA TIGERS'];
    if (t10Teams.some(t => teamStr.includes(t))) {
        return "Abu Dhabi T10 League 2026";
    }

    return rawSeries || 'Other Matches';
}

// Check if a match or series is an actual tournament with a valid points table
function isTournamentWithPointsTable(seriesTitle) {
    if (!seriesTitle) return false;
    const clean = seriesTitle.trim();
    const lower = clean.toLowerCase();

    // Never show points table for generic or miscellaneous buckets
    if (
        lower === 'other matches' ||
        lower === 'other match' ||
        lower === 'other series' ||
        lower === 'other' ||
        lower === 'international matches' ||
        lower === 'local matches' ||
        lower === 'friendly matches' ||
        lower === 'practice matches' ||
        lower === 'warm-up matches' ||
        lower === 'uncategorized'
    ) {
        return false;
    }

    // Bilateral tours (e.g. "Sri Lanka tour of Pakistan", "India tour of Australia") do NOT have points tables
    if (
        lower.includes(' tour of ') ||
        lower.includes(' in ')
    ) {
        // Unless it explicitly contains a tournament word like trophy / cup / championship / league
        const hasTourneyWord = ['trophy', 'cup', 'league', 'championship', 'tournament', 'wtc'].some(w => lower.includes(w));
        if (!hasTourneyWord) return false;
    }

    // Tournament keywords that actually have standings
    const tournamentIndicators = [
        'trophy', 'cup', 'league', 'championship', 'tournament', 'ipl', 'bbl', 'psl', 'cpl', 'bpl', 'hundred',
        'group', 'division', 'shield', 'wtc', 'world cup', 'asia cup', 'tri-series', 'quadrangular', 'challenge',
        'super smash', 'blast', 'premier', 't20 league', 't10', 'ranji', 'syed mushtaq', 'vijay hazare', 'deodhar', 'plate'
    ];

    return tournamentIndicators.some(w => lower.includes(w));
}

// Helper to detect if a match belongs to a specific group/pool (e.g. "Elite Group D", "Pool A")
function getMatchGroupName(m) {
    if (!m) return null;
    const raw = `${m.match_desc || ''} ${m.matchType || ''} ${m.name || ''}`;
    const match = raw.match(/(?:elite\s+group\s+[a-z0-9]+|plate\s+group|group\s+[a-z0-9]+|pool\s+[a-z0-9]+)/i);
    if (match) {
        return match[0].trim().replace(/\b\w/g, c => c.toUpperCase());
    }
    return null;
}

// Helper to compute a team standings list for a given array of matches
function computeStandingsForMatches(matches) {
    const teamsMap = {};

    const getOrInitTeam = (teamName) => {
        const cleanName = (teamName || '').trim();
        const code = getTeamCode(cleanName);
        const key = (code && code !== 'TBA') ? code : (cleanName.toLowerCase() || 'team');
        if (!teamsMap[key]) {
            teamsMap[key] = {
                name: cleanName || 'Team',
                code: code || 'TBA',
                played: 0,
                won: 0,
                lost: 0,
                tied: 0,
                nr: 0,
                points: 0,
                runsScored: 0,
                oversFaced: 0,
                runsConceded: 0,
                oversBowled: 0,
                form: [],
            };
        }
        return teamsMap[key];
    };

    matches.forEach(m => {
        const [t1Name, t2Name] = parseMatchTeams(m);
        const t1 = getOrInitTeam(t1Name);
        const t2 = getOrInitTeam(t2Name);

        const st = (m.status_text || '').toLowerCase();
        const isEnded = Boolean(m.matchEnded) || ['won by', ' won', 'beat', 'tied', 'drawn', 'complete', 'result'].some(w => st.includes(w));
        const isAbandoned = m.status === 'abandoned' || ['abandon', 'cancel', 'no result'].some(w => st.includes(w));

        if (isAbandoned) {
            t1.played += 1;
            t2.played += 1;
            t1.nr += 1;
            t2.nr += 1;
            t1.points += 1;
            t2.points += 1;
            t1.form.push('NR');
            t2.form.push('NR');
            return;
        }

        if (!isEnded) {
            return; // Not yet finished
        }

        t1.played += 1;
        t2.played += 1;

        if (st.includes('tied') || st.includes('drawn')) {
            t1.tied += 1;
            t2.tied += 1;
            t1.points += 1;
            t2.points += 1;
            t1.form.push('T');
            t2.form.push('T');
            return;
        }

        // Determine winner
        let winnerIsTeam1 = false;
        let winnerIsTeam2 = false;

        const winnerTeam = (m.winnerTeam || '').toLowerCase();
        const t1Lower = t1.name.toLowerCase();
        const t2Lower = t2.name.toLowerCase();
        const t1CodeLower = t1.code.toLowerCase();
        const t2CodeLower = t2.code.toLowerCase();

        if (winnerTeam) {
            if (winnerTeam.includes(t1Lower) || winnerTeam.includes(t1CodeLower)) winnerIsTeam1 = true;
            else if (winnerTeam.includes(t2Lower) || winnerTeam.includes(t2CodeLower)) winnerIsTeam2 = true;
        }

        if (!winnerIsTeam1 && !winnerIsTeam2 && st) {
            const wonMatch = st.match(/(.*?)\s+(?:won\s+by|won\s+the|beat)\s+/i);
            if (wonMatch) {
                const victor = wonMatch[1].trim().toLowerCase();
                if (victor.includes(t1Lower) || victor.includes(t1CodeLower) || t1Lower.includes(victor)) {
                    winnerIsTeam1 = true;
                } else if (victor.includes(t2Lower) || victor.includes(t2CodeLower) || t2Lower.includes(victor)) {
                    winnerIsTeam2 = true;
                }
            }
        }

        if (!winnerIsTeam1 && !winnerIsTeam2 && Array.isArray(m.score) && m.score.length >= 2) {
            const r1 = m.score[0]?.runs ?? m.score[0]?.r ?? 0;
            const r2 = m.score[1]?.runs ?? m.score[1]?.r ?? 0;
            if (r1 > r2) winnerIsTeam1 = true;
            else if (r2 > r1) winnerIsTeam2 = true;
        }

        if (winnerIsTeam1) {
            t1.won += 1;
            t1.points += 2;
            t1.form.push('W');
            t2.lost += 1;
            t2.form.push('L');
        } else if (winnerIsTeam2) {
            t2.won += 1;
            t2.points += 2;
            t2.form.push('W');
            t1.lost += 1;
            t1.form.push('L');
        } else {
            t1.tied += 1;
            t2.tied += 1;
            t1.points += 1;
            t2.points += 1;
            t1.form.push('D');
            t2.form.push('D');
        }

        // Calculate runs & overs for NRR if available
        if (Array.isArray(m.score) && m.score.length >= 2) {
            const s1 = m.score[0];
            const s2 = m.score[1];
            const r1 = s1?.runs ?? s1?.r ?? 0;
            const o1 = parseOversToDecimal(s1?.overs ?? s1?.o) || 20;
            const r2 = s2?.runs ?? s2?.r ?? 0;
            const o2 = parseOversToDecimal(s2?.overs ?? s2?.o) || 20;

            t1.runsScored += r1;
            t1.oversFaced += o1;
            t1.runsConceded += r2;
            t1.oversBowled += o2;

            t2.runsScored += r2;
            t2.oversFaced += o2;
            t2.runsConceded += r1;
            t2.oversBowled += o1;
        }
    });

    const list = Object.values(teamsMap).map(t => {
        let nrr = 0.000;
        if (t.oversFaced > 0 && t.oversBowled > 0) {
            const forRate = t.runsScored / t.oversFaced;
            const againstRate = t.runsConceded / t.oversBowled;
            nrr = (forRate - againstRate);
        }
        return {
            ...t,
            nrr: nrr > 0 ? `+${nrr.toFixed(3)}` : nrr.toFixed(3),
            nrrRaw: nrr,
            last5Form: t.form.slice(-5).reverse(),
        };
    });

    list.sort((a, b) => {
        if (b.points !== a.points) return b.points - a.points;
        if (b.won !== a.won) return b.won - a.won;
        return b.nrrRaw - a.nrrRaw;
    });

    return list;
}

// Compute points table for any series dynamically from all matches
function computeSeriesPointsTable(seriesName, allMatches) {
    if (!seriesName) return null;
    const cleanSeries = seriesName.trim();
    if (!isTournamentWithPointsTable(cleanSeries)) return null;

    const normSeries = cleanSeries.toLowerCase();
    const seriesMatches = (allMatches || []).filter(m => {
        const s = resolveSeriesName(m).trim().toLowerCase();
        if (!s || s === 'other matches' || s === 'international matches') return false;
        return s === normSeries;
    });

    if (seriesMatches.length === 0) return null;

    // Check if matches belong to distinct groups/pools (e.g. Group A, Group B, Group C, Group D)
    const groupMatchesMap = {};
    seriesMatches.forEach(m => {
        const gName = getMatchGroupName(m) || 'Standings';
        if (!groupMatchesMap[gName]) {
            groupMatchesMap[gName] = [];
        }
        groupMatchesMap[gName].push(m);
    });

    const groupKeys = Object.keys(groupMatchesMap);
    let computedGroups = null;
    if (groupKeys.length > 1) {
        groupKeys.sort((a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }));
        computedGroups = groupKeys.map(gName => ({
            groupName: gName,
            teams: computeStandingsForMatches(groupMatchesMap[gName])
        }));
    }

    const overallStandings = computeStandingsForMatches(seriesMatches);

    return {
        seriesName,
        totalMatches: seriesMatches.length,
        completedMatches: seriesMatches.filter(m => Boolean(m.matchEnded)).length,
        standings: overallStandings,
        groups: computedGroups,
        matches: seriesMatches,
    };
}

// ==================== CRICBUZZ-STYLE MATCH CARD COMPONENT ====================
function MatchCard({ match, type, onSelectSeries, onQuickScorecard, onOpenPointsTable, onOpenSchedule, highlightedPlayer = null }) {
    const stLower = (match.status_text || '').toLowerCase();
    const isInningsBreak = ['innings break', 'inn break', 'break', 'lunch', 'tea', 'dinner', 'strategic timeout', 'drinks'].some(w => stLower.includes(w));
    const hasLiveScore = Array.isArray(match.score) && match.score.length > 0;
    const isLive = type === 'live' || (type === 'upcoming' && hasLiveScore) || isInningsBreak;
    const isUpcoming = type === 'upcoming' && !hasLiveScore && !isInningsBreak;
    const isRecent = type === 'recent' && !isInningsBreak;
    const isArchives = type === 'archives' && !isInningsBreak;
    const isDismissed = Boolean(match.is_dismissed || stLower === 'match dismissed');
    const isFinished = isRecent || isArchives || (match.matchEnded ?? false) || ['won by', ' won', 'beat', 'tied', 'drawn', 'complete', 'result'].some(w => stLower.includes(w));

    const seriesTitle = resolveSeriesName(match);
    const [team1Name, team2Name] = parseMatchTeams(match);
    const team1Code = getTeamCode(team1Name);
    const team2Code = getTeamCode(team2Name);

    const { team1Score, team2Score } = getScoresForTeams(match, team1Name, team2Name, isFinished);

    const matchUrl = match.is_local
        ? (match.match_url || `/matches/${match.local_id || (match.id ? String(match.id).replace('local_', '') : '')}`)
        : `/live-scores/${match.id}?tab=scorecard`;

    const handleCardClick = (e) => {
        if (e.target.closest('button') || e.target.closest('a')) {
            return;
        }
        window.location.href = matchUrl;
    };

    return (
        <div
            onClick={handleCardClick}
            className={`rounded-2xl border transition-all duration-200 flex flex-col justify-between overflow-hidden group cursor-pointer bg-white hover:bg-slate-50/90 dark:bg-[#131b2e] dark:hover:bg-[#162138] relative ${
                isLive
                    ? (isInningsBreak
                        ? 'border-amber-500/40 hover:border-amber-500/70 shadow-md dark:shadow-xl hover:shadow-amber-500/10'
                        : 'border-rose-500/40 hover:border-rose-500/70 shadow-md dark:shadow-xl hover:shadow-rose-500/10')
                    : isDismissed
                        ? 'border-rose-400/30 hover:border-rose-500/50 shadow-md'
                        : 'border-slate-200 dark:border-white/10 hover:border-indigo-400 dark:hover:border-indigo-500/50 shadow-sm dark:shadow-xl hover:shadow-indigo-500/10'
            }`}
        >
            {/* Top Indicator Strip for Live Matches */}
            {isLive && (
                <div className={`h-1 w-full ${isInningsBreak ? 'bg-gradient-to-r from-amber-500 via-orange-500 to-amber-400' : 'bg-gradient-to-r from-rose-500 via-red-500 to-amber-500'}`}></div>
            )}

            <div className="p-4 sm:p-5 space-y-3">
                {/* Header Tag Row: Series Title & Match Format (Cricbuzz Style) */}
                <div className="flex items-center justify-between gap-2">
                    <div className="min-w-0 flex-1">
                        {seriesTitle ? (
                            <button
                                type="button"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    onSelectSeries && onSelectSeries(seriesTitle);
                                }}
                                className="text-xs font-semibold text-slate-500 hover:text-indigo-600 dark:text-slate-400 dark:hover:text-indigo-300 truncate max-w-full text-left transition block"
                                title={`Click to filter by ${seriesTitle}`}
                            >
                                {seriesTitle}
                            </button>
                        ) : match.venue ? (
                            <span className="text-xs font-semibold text-slate-500 dark:text-slate-400 truncate flex items-center gap-1" title={match.venue}>
                                <MapPin className="w-3 h-3 text-slate-400 dark:text-slate-500 shrink-0" />
                                {match.venue.split(',')[0]}
                            </span>
                        ) : (
                            <span className="text-xs font-semibold text-slate-500 dark:text-slate-400 truncate block">
                                {match.name}
                            </span>
                        )}
                    </div>

                    <div className="flex items-center gap-1.5 shrink-0">
                        {isLive && (
                            <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-black bg-rose-500/15 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 border border-rose-500/30">
                                <span className="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                LIVE
                            </span>
                        )}
                        {isInningsBreak && (
                            <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-black bg-amber-500/15 dark:bg-amber-500/20 text-amber-700 dark:text-amber-400 border border-amber-500/30">
                                BREAK
                            </span>
                        )}
                        {isUpcoming && (
                            <span className="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-black bg-indigo-50 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30">
                                UPCOMING
                            </span>
                        )}
                        <span className="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10">
                            {match.matchType || 'Match'}
                        </span>
                    </div>
                </div>

                {/* Additional Badges if Network / Community / Stream / Player */}
                {(highlightedPlayer || match.is_network_match || (match.is_local && !match.is_network_match) || match.stream_url) && (
                    <div className="flex items-center gap-1.5 flex-wrap">
                        {highlightedPlayer && (
                            (match.name || '').toLowerCase().includes((highlightedPlayer.country || '').toLowerCase()) ||
                            (Array.isArray(match.teams) && match.teams.some(t => (t || '').toLowerCase().includes((highlightedPlayer.country || '').toLowerCase())))
                        ) && (
                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-black bg-indigo-50 dark:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/40">
                                🏏 {highlightedPlayer.name}'s Team
                            </span>
                        )}
                        {match.is_network_match && (
                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-black bg-emerald-50 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30">
                                ⭐ My Network
                            </span>
                        )}
                        {match.is_local && !match.is_network_match && (
                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-black bg-purple-50 dark:bg-purple-500/20 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-500/30">
                                🏏 Community
                            </span>
                        )}
                        {match.stream_url && (
                            <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-black bg-rose-50 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30">
                                🎥 Stream
                            </span>
                        )}
                    </div>
                )}

                {/* Two Distinct Team Rows (Cricbuzz Core UI) */}
                <div className="space-y-2.5 py-1">
                    {/* Team 1 Row */}
                    <div className="flex items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5 min-w-0">
                            <div className="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-white/10 flex flex-col items-center justify-center shrink-0 shadow-xs px-0.5">
                                <span className="text-[10px] font-black text-indigo-600 dark:text-indigo-300 uppercase leading-none">
                                    {team1Code.slice(0, 3)}
                                </span>
                                {team1Name && (
                                    <span className="text-[7px] text-slate-500 dark:text-slate-400 truncate max-w-[28px] uppercase tracking-tighter leading-none mt-0.5">
                                        {team1Name.slice(0, 4)}
                                    </span>
                                )}
                            </div>
                            <span className="font-extrabold text-slate-900 dark:text-slate-100 text-sm sm:text-base tracking-tight truncate max-w-[130px] sm:max-w-[170px]" title={team1Name}>
                                {team1Name || team1Code}
                            </span>
                        </div>
                        <div className="text-right shrink-0">
                            {team1Score ? (
                                <span className="text-sm sm:text-base font-black text-slate-900 dark:text-white font-mono tracking-tight">
                                    {team1Score}
                                </span>
                            ) : isUpcoming ? (
                                <span className="text-xs text-slate-400 dark:text-slate-500 font-medium">Starts soon</span>
                            ) : null}
                        </div>
                    </div>

                    {/* Team 2 Row */}
                    <div className="flex items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5 min-w-0">
                            <div className="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-white/10 flex flex-col items-center justify-center shrink-0 shadow-xs px-0.5">
                                <span className="text-[10px] font-black text-indigo-600 dark:text-indigo-300 uppercase leading-none">
                                    {team2Code.slice(0, 3)}
                                </span>
                                {team2Name && (
                                    <span className="text-[7px] text-slate-500 dark:text-slate-400 truncate max-w-[28px] uppercase tracking-tighter leading-none mt-0.5">
                                        {team2Name.slice(0, 4)}
                                    </span>
                                )}
                            </div>
                            <span className="font-extrabold text-slate-900 dark:text-slate-100 text-sm sm:text-base tracking-tight truncate max-w-[130px] sm:max-w-[170px]" title={team2Name}>
                                {team2Name || team2Code}
                            </span>
                        </div>
                        <div className="text-right shrink-0">
                            {team2Score ? (
                                <span className="text-sm sm:text-base font-black text-slate-900 dark:text-white font-mono tracking-tight">
                                    {team2Score}
                                </span>
                            ) : null}
                        </div>
                    </div>
                </div>

                {/* Match Status Text (Cricbuzz Style highlight below teams) */}
                {match.status_text ? (
                    <div className="pt-0.5 space-y-1">
                        <p className={`text-xs sm:text-sm font-semibold truncate ${
                            isLive || ['opt to', 'elected to', 'chose to', 'target', 'need', 'require', 'trail', 'lead'].some(w => stLower.includes(w))
                                ? 'text-rose-600 dark:text-rose-400'
                                : (isFinished || ['won', 'beat', 'tied', 'drawn'].some(w => stLower.includes(w)))
                                    ? 'text-emerald-600 dark:text-emerald-400'
                                    : 'text-amber-600 dark:text-amber-400'
                        }`}>
                            {match.status_text}
                        </p>
                        {isLive && Array.isArray(match.current_batsmen) && match.current_batsmen.length > 0 && (
                            <div className="flex items-center gap-2 text-[11px] text-slate-500 dark:text-slate-400 font-mono truncate">
                                {match.current_batsmen.map((b, idx) => (
                                    <span key={idx} className={b.is_striker ? 'text-emerald-600 dark:text-emerald-300 font-bold' : ''}>
                                        {b.is_striker ? '*' : ''}{b.name} {b.runs ?? 0}{b.balls !== undefined ? `(${b.balls})` : ''}
                                    </span>
                                ))}
                                {match.current_bowler && (
                                    <span className="text-slate-400 dark:text-slate-500 truncate">
                                        • {match.current_bowler.name} {match.current_bowler.wickets ?? 0}/{match.current_bowler.runs ?? 0}
                                    </span>
                                )}
                            </div>
                        )}
                    </div>
                ) : isUpcoming && match.dateTimeGMT ? (
                    <div className="pt-0.5">
                        <p className="text-xs text-indigo-600 dark:text-indigo-300 font-medium flex items-center gap-1.5">
                            <Clock className="w-3.5 h-3.5 text-indigo-500 dark:text-indigo-400 shrink-0" />
                            <span>Starts: {match.dateTimeGMT} GMT</span>
                        </p>
                    </div>
                ) : null}
            </div>

            {/* Cricbuzz Style Footer Action Bar */}
            <div className="px-4 py-2.5 sm:px-5 sm:py-3 bg-slate-50 dark:bg-slate-950/80 border-t border-slate-100 dark:border-white/5 flex items-center justify-between text-[11px] font-bold tracking-wider uppercase">
                {/* Match Center Link */}
                <a
                    href={matchUrl}
                    onClick={(e) => e.stopPropagation()}
                    className="text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300 flex items-center gap-1 transition-colors font-extrabold"
                >
                    <span>{match.is_local ? 'SCORECARD' : 'MATCH CENTER'}</span>
                    <ChevronRight className="w-3.5 h-3.5" />
                </a>

                <div className="flex items-center gap-3">
                    {match.preview_url ? (
                        <a
                            href={match.preview_url}
                            onClick={(e) => e.stopPropagation()}
                            className="text-amber-600 hover:text-amber-700 dark:text-amber-400 dark:hover:text-amber-300 transition-colors font-extrabold"
                            title="Read Match Preview & Pitch Report"
                        >
                            PREVIEW
                        </a>
                    ) : null}

                    {match.is_local && match.stream_url ? (
                        <a
                            href={`/matches/${match.local_id || (match.id ? String(match.id).replace('local_', '') : '')}/broadcast`}
                            onClick={(e) => e.stopPropagation()}
                            className="text-rose-600 hover:text-rose-700 dark:text-rose-400 dark:hover:text-rose-300 flex items-center gap-1 transition-colors"
                            title="Watch Live Video Stream"
                        >
                            <span className="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                            <span>WATCH 📺</span>
                        </a>
                    ) : null}

                    {match.tournament_url ? (
                        <>
                            <a
                                href={`${match.tournament_url}?tab=table`}
                                onClick={(e) => e.stopPropagation()}
                                className="text-slate-500 hover:text-amber-400 dark:text-slate-400 dark:hover:text-amber-300 transition-colors"
                                title={`View Points Table for ${seriesTitle}`}
                            >
                                POINTS TABLE
                            </a>
                            <a
                                href={`${match.tournament_url}?tab=fixtures`}
                                onClick={(e) => e.stopPropagation()}
                                className="text-slate-500 hover:text-indigo-400 dark:text-slate-400 dark:hover:text-indigo-300 transition-colors"
                                title={`View Schedule for ${seriesTitle}`}
                            >
                                SCHEDULE
                            </a>
                            <a
                                href={`${match.tournament_url}?tab=stats`}
                                onClick={(e) => e.stopPropagation()}
                                className="text-emerald-500 hover:text-emerald-400 transition-colors font-extrabold"
                                title={`View Batting & Bowling Stats for ${seriesTitle}`}
                            >
                                STATS
                            </a>
                        </>
                    ) : (
                        <>
                            {isTournamentWithPointsTable(seriesTitle) && (
                                <button
                                    type="button"
                                    onClick={(e) => {
                                        e.stopPropagation();
                                        if (onOpenPointsTable) {
                                            onOpenPointsTable(seriesTitle, match);
                                        } else if (onSelectSeries) {
                                            onSelectSeries(seriesTitle);
                                        }
                                    }}
                                    className="text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white transition-colors"
                                    title={`View Points Table for ${seriesTitle}`}
                                >
                                    POINTS TABLE
                                </button>
                            )}

                            <button
                                type="button"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    if (onOpenSchedule) {
                                        onOpenSchedule(seriesTitle, match);
                                    } else if (onSelectSeries) {
                                        onSelectSeries(seriesTitle);
                                    }
                                }}
                                className="text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white transition-colors"
                                title={`View Upcoming Matches & Schedule for ${seriesTitle}`}
                            >
                                SCHEDULE
                            </button>
                        </>
                    )}
                </div>
            </div>
        </div>
    );
}

function formatScheduleDate(match) {
    if (match.dateStr && match.timeStr) {
        return `${match.dateStr} • ${match.timeStr}`;
    }
    const val = match.startDateMs || match.dateTimeGMT || match.match_date;
    if (!val) return 'Date TBA';
    try {
        const d = new Date(typeof val === 'number' ? val : (isNaN(val) ? val : Number(val)));
        if (isNaN(d.getTime())) return match.status_text || 'Date TBA';
        return d.toLocaleDateString(undefined, {
            weekday: 'short',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch (e) {
        return match.status_text || 'Date TBA';
    }
}
