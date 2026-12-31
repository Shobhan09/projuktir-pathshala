import { useEffect, useRef, useState } from 'react';
import { useLanguage } from '../../context/LanguageContext';
import { hero, tickerItems } from '../../content/sections';
import './TopTicker.css';

const PIXELS_PER_SECOND = 35;

/* The cards of the hero section and then the items of the strip itself */
export default function TopTicker() {
    const { t } = useLanguage();
    const groupRef = useRef(null);
    const [seconds, setSeconds] = useState(120);

    // The text is longer in one language, so the time changes to keep the same speed
    useEffect(() => {
        const group = groupRef.current; // still there when the strip leaves the page
        const observer = new ResizeObserver(() => {
            setSeconds(group.offsetWidth / PIXELS_PER_SECOND || 120);
        });

        observer.observe(group);
        return () => observer.disconnect();
    }, []);

    /* The items are shown twice, so the strip is never empty on a wide screen */
    const allItems = [...hero.cards, ...tickerItems];
    const repeatedItems = [...allItems, ...allItems];
    const items = repeatedItems.map((item, index) => (
        <span key={index}>
            <i className={item.icon}></i> {item.title && <b>{t(item.title)}</b>} {t(item.text)}
        </span>
    ));

    return (
        <div className="ticker">
            <div className="ticker-fade">
                <div className="ticker-track" style={{ animationDuration: `${seconds}s` }}>
                    <div className="ticker-group" ref={groupRef}>
                        {items}
                    </div>
                    <div className="ticker-group" aria-hidden="true">
                        {items}
                    </div>
                </div>
            </div>
        </div>
    );
}
