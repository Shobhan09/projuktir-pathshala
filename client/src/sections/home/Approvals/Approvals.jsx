import { useEffect, useRef, useState } from 'react';
import { useLanguage } from '../../../context/LanguageContext';
import { approvals } from '../../../content/sections';
import Section from '../../../components/Section/Section';
import Container from '../../../components/Container/Container';
import SectionTitle from '../../../components/SectionTitle/SectionTitle';
import Reveal from '../../../components/Reveal/Reveal';
import './Approvals.css';

const SPEED_PX_PER_SECOND = 60;
const FALLBACK_VIEWPORT_WIDTH = 1800;
const FALLBACK_STEP_WIDTH = 272; // 250px card + 22px gap

export default function Approvals() {
    const { t } = useLanguage();
    const logos = (approvals.logos || []).filter((logo) => logo && logo.image);
    const count = logos.length;

    const sliderRef = useRef(null);
    const groupRef = useRef(null);

    const initialRepeats = count > 0 ? Math.max(1, Math.ceil(FALLBACK_VIEWPORT_WIDTH / (count * FALLBACK_STEP_WIDTH))) : 1;
    const [repeatCount, setRepeatCount] = useState(initialRepeats);
    const [duration, setDuration] = useState(() =>
        Math.max(12, Math.round((initialRepeats * Math.max(1, count) * FALLBACK_STEP_WIDTH) / SPEED_PX_PER_SECOND))
    );

    useEffect(() => {
        if (!count) return;
        const slider = sliderRef.current;
        const group = groupRef.current;
        if (!slider || !group) return;

        function measure() {
            const firstCard = group.firstElementChild;
            if (!firstCard) return;

            const sliderWidth = slider.clientWidth;
            const styles = getComputedStyle(group);
            const gap = parseFloat(styles.columnGap || styles.gap) || 22;
            const cardWidth = firstCard.getBoundingClientRect().width;
            const oneSetWidth = count * (cardWidth + gap);
            if (!oneSetWidth) return;

            // Keep one half of the track wider than the viewport so removing logos never leaves a gap
            const neededRepeats = Math.max(1, Math.ceil((sliderWidth + gap) / oneSetWidth));
            const halfTrackWidth = neededRepeats * oneSetWidth;
            const nextDuration = Math.max(10, Number((halfTrackWidth / SPEED_PX_PER_SECOND).toFixed(2)));

            setRepeatCount((prev) => (prev === neededRepeats ? prev : neededRepeats));
            setDuration((prev) => (Math.abs(prev - nextDuration) < 0.2 ? prev : nextDuration));
        }

        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(slider);
        return () => observer.disconnect();
    }, [count]);

    if (!count) return null;

    function renderGroup(isDuplicate) {
        const cards = [];
        for (let copy = 0; copy < repeatCount; copy++) {
            const hidden = isDuplicate || copy > 0;
            for (let index = 0; index < count; index++) {
                const logo = logos[index];
                cards.push(
                    <li
                        key={`${copy}-${index}`}
                        className="approval-card"
                        aria-hidden={hidden || undefined}
                    >
                        <img src={logo.image} alt={hidden ? '' : logo.name || ''} />
                    </li>
                );
            }
        }
        return cards;
    }

    return (
        <Section background="light" id="approvals">
            <Container>
                <Reveal>
                    <SectionTitle title={t(approvals.title)} text={t(approvals.text)} />
                </Reveal>

                <Reveal order={1}>
                    <div ref={sliderRef} className="approval-marquee">
                        <div
                            className="approval-track"
                            style={{ '--marquee-duration': `${duration}s` }}
                        >
                            <ul ref={groupRef} className="approval-group">
                                {renderGroup(false)}
                            </ul>
                            <ul className="approval-group" aria-hidden="true">
                                {renderGroup(true)}
                            </ul>
                        </div>
                    </div>
                </Reveal>
            </Container>
        </Section>
    );
}
