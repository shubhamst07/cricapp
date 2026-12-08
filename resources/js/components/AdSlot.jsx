import React, { useEffect, useState } from 'react';

export default function AdSlot({
    type = 'leaderboard', // 'leaderboard', 'infeed', 'sticky-bottom', 'sidebar'
    slotId = '',
    className = ''
}) {
    const [isDismissed, setIsDismissed] = useState(false);
    const [adsenseClientId, setAdsenseClientId] = useState('');
    const [resolvedSlot, setResolvedSlot] = useState('');

    useEffect(() => {
        if (typeof window !== 'undefined') {
            const id = window.ADSENSE_CLIENT_ID || document.querySelector('meta[name="adsense-client"]')?.getAttribute('content') || '';
            const fallbackBannerSlot = document.querySelector('meta[name="adsense-banner-slot"]')?.getAttribute('content') || '';
            const numericSlot = /^\d+$/.test(String(slotId || '').trim())
                ? String(slotId).trim()
                : (/^\d+$/.test(fallbackBannerSlot.trim()) ? fallbackBannerSlot.trim() : '');

            setAdsenseClientId(id);
            setResolvedSlot(numericSlot);

            if (id && numericSlot && window.adsbygoogle) {
                try {
                    (window.adsbygoogle = window.adsbygoogle || []).push({});
                } catch (e) {
                    // ignore
                }
            }
        }
    }, [type, slotId]);

    if (isDismissed || !adsenseClientId || !resolvedSlot) {
        return null;
    }

    const adFormat = (type === 'leaderboard' || type === 'sticky-bottom') ? 'horizontal' : 'auto';

    return (
        <div className={`overflow-hidden text-center my-3 ${className}`}>
            <span className="block text-[9px] uppercase tracking-wider text-slate-500 font-bold mb-1">
                Advertisement
            </span>
            <ins
                className="adsbygoogle block"
                style={{ display: 'block' }}
                data-ad-client={adsenseClientId}
                data-ad-slot={resolvedSlot}
                data-ad-format={adFormat}
                data-full-width-responsive="true"
            ></ins>
        </div>
    );
}
