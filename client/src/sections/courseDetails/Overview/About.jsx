import { useState } from 'react';
import { useLanguage } from '../../../context/LanguageContext';
import { overview } from '../../../content/sections';

/* From here on the text is folded: about ten lines */
const LONG = 700;

/* The whole description of the course: [{ kind: 'title', 'item' or 'text', text }] */
export default function About({ pieces }) {
    const { t } = useLanguage();
    const [isOpen, setIsOpen] = useState(false);
    const isLong = pieces.reduce((sum, { text }) => sum + text.length + 60, 0) > LONG; // 60: a line may be short

    return (
        <>
            <h2 className="line-above">
                <i className="fa-solid fa-circle-info"></i>
                {t(overview.aboutTitle)}
            </h2>
            <div className={`about-course ${isLong && !isOpen ? 'folded' : ''}`}>
                {pieces.map(({ kind, text }, index) => {
                    if (kind === 'title') return <h3 key={index}>{text}</h3>;
                    return (
                        <p key={index} className={kind === 'item' ? 'about-item' : undefined}>
                            {text}
                        </p>
                    );
                })}
            </div>
            {isLong && (
                <button type="button" className="about-more" aria-expanded={isOpen} onClick={() => setIsOpen(!isOpen)}>
                    {t(isOpen ? overview.less : overview.more)}{' '}
                    <i className={`fa-solid fa-chevron-${isOpen ? 'up' : 'down'}`}></i>
                </button>
            )}
        </>
    );
}
