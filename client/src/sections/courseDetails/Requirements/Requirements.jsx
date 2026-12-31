import { useLanguage } from '../../../context/LanguageContext';
import { requirements } from '../../../content/sections';
import { getCourseDetails } from '../../../utils/courses';
import ContentBlock from '../../../components/ContentBlock/ContentBlock';
import './Requirements.css';

/* Who the course is for, and what you need to start: only what the teacher gave */
export default function Requirements({ course }) {
    const { t } = useLanguage();
    const { audience = [], needs = [] } = getCourseDetails(course);
    const lists = requirements
        .map((list, index) => ({ ...list, items: [audience, needs][index] ?? [] }))
        .filter(({ items }) => items.length > 0);
    if (lists.length === 0) return null;

    return (
        <ContentBlock>
            <div className="requirements">
                {lists.map((list) => (
                    <div key={list.icon}>
                        <h3>
                            <i className={list.icon} style={{ color: `var(--${list.color})` }}></i> {t(list.title)}
                        </h3>
                        <ul className="dot-list">
                            {list.items.map((item, index) => (
                                <li key={index}>{t(item)}</li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
        </ContentBlock>
    );
}
