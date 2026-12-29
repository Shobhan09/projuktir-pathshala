import { useLanguage } from '../../../context/LanguageContext';
import { coursesPage } from '../../../content/sections';
import './CourseGroups.css';

/* The two parts of the page: online and offline courses, and recorded courses. One is open at a time */
export default function CourseGroups({ browser }) {
    const { t, formatNumber } = useLanguage();

    return (
        <div className="course-groups">
            {coursesPage.groups.map(({ id, icon, name, text }) => (
                <button
                    key={id}
                    type="button"
                    className={id === browser.filters.group ? 'active' : ''}
                    aria-pressed={id === browser.filters.group}
                    onClick={() => browser.chooseGroup(id)}
                >
                    <i className={icon}></i>
                    <span className="course-group-name">
                        <b>{t(name)}</b>
                        <small>{t(text)}</small>
                    </span>
                    <span className="course-group-count">{formatNumber(browser.countInGroup(id))}</span>
                </button>
            ))}
        </div>
    );
}
