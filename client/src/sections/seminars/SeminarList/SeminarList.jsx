import { useState } from 'react';
import { useNow } from '../../../context/BrowserContext';
import { useLanguage } from '../../../context/LanguageContext';
import { seminarPage, seminars as homeSeminars, seminarsPage } from '../../../content/sections';
import { courseLink, findCourse } from '../../../utils/courses';
import { getClock, getDateText, getDayName } from '../../../utils/dates';
import { isSeminarOver, seminarLink } from '../../../utils/seminars';
import SeminarButton from '../../../components/SeminarButton/SeminarButton';
import SmartLink from '../../../components/SmartLink/SmartLink';
import './SeminarList.css';

const ALL = 'all';
const UPCOMING = 'upcoming';
const ONLINE = 'online';
const OFFLINE = 'offline';
const PAST = 'past';

/* All free seminars managed in the dashboard, upcoming first */
export default function SeminarList({ items }) {
    const { t, formatNumber } = useLanguage();
    const now = useNow();
    const [filter, setFilter] = useState(ALL);

    const sorted = [...items].sort((a, b) => {
        const aOver = isSeminarOver(a, now);
        const bOver = isSeminarOver(b, now);
        if (aOver !== bOver) return aOver ? 1 : -1;
        const aTime = new Date(a.date).getTime();
        const bTime = new Date(b.date).getTime();
        return aOver ? bTime - aTime : aTime - bTime;
    });

    function matches(seminar, tab) {
        if (tab === ALL) return true;
        if (tab === UPCOMING) return !isSeminarOver(seminar, now);
        if (tab === PAST) return isSeminarOver(seminar, now);
        return seminar.venue === tab;
    }

    const count = (tab) => sorted.filter((seminar) => matches(seminar, tab)).length;
    const tabs = [
        { id: ALL, name: seminarsPage.all },
        { id: UPCOMING, name: seminarsPage.upcoming },
        { id: ONLINE, name: homeSeminars.venueNames.online },
        { id: OFFLINE, name: homeSeminars.venueNames.offline },
        { id: PAST, name: seminarsPage.past },
    ].filter(({ id }) => count(id) > 0);

    const shown = sorted.filter((seminar) => matches(seminar, filter));

    return (
        <>
            <div className="seminar-tabs">
                {tabs.map(({ id, name }) => (
                    <button
                        key={id}
                        type="button"
                        className={id === filter ? 'active' : ''}
                        aria-pressed={id === filter}
                        onClick={() => setFilter(id)}
                    >
                        {t(name)} <span>{formatNumber(count(id))}</span>
                    </button>
                ))}
            </div>

            <ul className="seminar-list">
                {shown.map((seminar) => (
                    <SeminarCard key={seminar.id} seminar={seminar} now={now} />
                ))}
            </ul>
        </>
    );
}

function SeminarCard({ seminar, now }) {
    const { t, formatNumber } = useLanguage();
    const course = findCourse(seminar.courseId);
    const date = new Date(seminar.date);
    const isOver = isSeminarOver(seminar, now);

    return (
        <li className={`seminar-row-card${isOver ? ' is-past' : ''}`}>
            {course?.image ? (
                <SmartLink link={courseLink(course)} className="seminar-row-photo">
                    <img src={course.image} alt="" loading="lazy" />
                </SmartLink>
            ) : (
                <div className="seminar-row-photo seminar-row-placeholder" aria-hidden="true">
                    <i className="fa-solid fa-chalkboard-user"></i>
                </div>
            )}

            <div className="seminar-row-info">
                <div className="seminar-row-badges">
                    <span className={`venue ${seminar.venue}`}>{t(homeSeminars.venueNames[seminar.venue])}</span>
                    <span className={`seminar-row-status ${isOver ? 'closed' : 'open'}`}>
                        {t(isOver ? seminarsPage.closed : seminarsPage.open)}
                    </span>
                </div>
                <h2>
                    <SmartLink link={seminarLink(seminar)}>{t(seminar.title)}</SmartLink>
                </h2>
                {seminar.about && t(seminar.about) && <p className="seminar-row-about">{t(seminar.about)}</p>}
                {course && <p className="seminar-row-mentor">{t(course.mentor)}</p>}
            </div>

            <ul className="seminar-row-meta">
                <li>
                    <i className="fa-regular fa-calendar"></i>{' '}
                    <b>
                        {t(getDayName(date))}, {t(getDateText(date))}
                    </b>
                </li>
                <li>
                    <i className="fa-regular fa-clock"></i> {t(getClock(date))}
                </li>
                <li>
                    <i className={seminar.venue === 'online' ? 'fa-solid fa-video' : 'fa-solid fa-location-dot'}></i>{' '}
                    {t(seminarPage.venues[seminar.venue])}
                </li>
                {!isOver && seminar.seats > 0 && (
                    <li>
                        <i className="fa-solid fa-chair"></i> <b>{formatNumber(seminar.seatsLeft)}</b>{' '}
                        {t(seminarsPage.seatsLeftText)}
                    </li>
                )}
            </ul>

            <div className="seminar-row-action">
                <SeminarButton seminar={seminar} color={isOver ? 'outline' : 'primary'}>
                    {t(isOver ? homeSeminars.detailsText : homeSeminars.registerText)}
                </SeminarButton>
            </div>
        </li>
    );
}
