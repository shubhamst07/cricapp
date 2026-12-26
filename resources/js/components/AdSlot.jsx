import React, { useEffect, useRef, useState } from 'react';

export default function AdSlot({
    type = 'leaderboard', // 'leaderboard', 'infeed', 'sticky-bottom', 'sidebar'
    slotId = '',
    className = ''
}) {
    const [isDismissed, setIsDismissed] = useState(false);
    const [adsenseClientId, setAdsenseClientId] = useState('');
    const [resolvedSlot, setResolvedSlot] = useState('');
    const pushedRef = useRef(false);

    useEffect(() => {
        if (typeof window !== 'undefined') {
            const id = window.ADSENSE_CLIENT_ID || document.querySelector('meta[name="adsense-client"]')?.getAttribute('content') || '';
            const fallbackBannerSlot = document.querySelector('meta[name="adsense-banner-slot"]')?.getAttribute('content') || '';
            const numericSlot = /^\d+$/.test(String(slotId || '').trim())
                ? String(slotId).trim()
                : (/^\d+$/.test(fallbackBannerSlot.trim()) ? fallbackBannerSlot.trim() : '');

            setAdsenseClientId(id);
            setResolvedSlot(numericSlot);
            pushedRef.current = false;
        }
    }, [type, slotId]);

    useEffect(() => {
        if (typeof window === 'undefined' || isDismissed || !adsenseClientId || !resolvedSlot || pushedRef.current) {
            return;
        }
        try {
            (window.adsbygoogle = window.adsbygoogle || []).push({});
            pushedRef.current = true;
        } catch (e) {
            // ignore
        }
    }, [isDismissed, adsenseClientId, resolvedSlot]);

    if (isDismissed || !adsenseClientId || !resolvedSlot) {
        return null;
    }

    const adFormat = (type === 'leaderboard' || type === 'sticky-bottom') ? 'horizontal' : 'auto';
    const minHeightClass = (type === 'leaderboard' || type === 'sticky-bottom')
        ? 'min-h-[90px] sm:min-h-[100px]'
        : 'min-h-[250px]';
    const insMinHeight = (type === 'leaderboard' || type === 'sticky-bottom') ? '72px' : '220px';

    return (
        <div className={`overflow-hidden text-center my-3 rounded-xl bg-slate-100/50 dark:bg-white/[0.02] border border-slate-200/60 dark:border-white/5 px-2 py-2 ${minHeightClass} ${className}`}>
            <span className="block text-[9px] uppercase tracking-wider text-slate-500 font-bold mb-1">
                Advertisement
            </span>
            <ins
                className="adsbygoogle block"
                style={{ display: 'block', minHeight: insMinHeight }}
                data-ad-client={adsenseClientId}
                data-ad-slot={resolvedSlot}
                data-ad-format={adFormat}
                data-full-width-responsive="true"
            ></ins>
        </div>
    );
}
