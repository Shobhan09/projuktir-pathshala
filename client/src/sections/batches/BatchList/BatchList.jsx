import { useState } from 'react';
import { useNavigate } from '../../../router/router';
import { useCart } from '../../../context/CartContext';
import { useLanguage } from '../../../context/LanguageContext';
import { batches, batchesPage } from '../../../content/sections';
import { courseLink } from '../../../utils/courses';
import Button from '../../../components/Button/Button';
import SmartLink from '../../../components/SmartLink/SmartLink';
import './BatchList.css';

const ALL = 'all';

/* openBatches: [{ course, batch, price }], see getOpenBatches in utils/courses.js */
export default function BatchList({ openBatches }) {
    const { t, formatNumber } = useLanguage();
    const [mode, setMode] = useState(ALL);

    const count = (id) => openBatches.filter(({ batch }) => id === ALL || batch.id === id).length;
    const tabs = [{ id: ALL, name: batchesPage.all }, ...batches.list].filter(({ id }) => count(id) > 0);
    const shown = openBatches.filter(({ batch }) => mode === ALL || batch.id === mode);

    return (
        <>
            <div className="batch-tabs">
                {tabs.map(({ id, name }) => (
                    <button
                        key={id}
                        type="button"
                        className={id === mode ? 'active' : ''}
                        aria-pressed={id === mode}
                        onClick={() => setMode(id)}
                    >
                        {t(name)} <span>{formatNumber(count(id))}</span>
                    </button>
                ))}
            </div>

            <ul className="batch-list">
                {shown.map((item) => (
                    <BatchRow key={`${item.course.id} ${item.batch.number ?? item.batch.id}`} {...item} />
                ))}
            </ul>
        </>
    );
}

function BatchRow({ course, batch, price }) {
    const { t, formatNumber } = useLanguage();
    const { putInCart } = useCart();
    const navigate = useNavigate();
    const link = courseLink(course);

    function book() {
        putInCart(course.id, batch.id);
        navigate('/cart');
    }

    const isOpen = batch.status === 'open';

    return (
        <li className="batch-row">
            <SmartLink link={link} className="batch-row-photo">
                <img src={course.image} alt="" loading="lazy" />
            </SmartLink>

            <div className="batch-row-course">
                <span className={`batch-row-mode ${batch.type}`}>{t(batch.name)}</span>
                <span className={isOpen ? 'batch-row-open' : 'batch-row-upcoming'}>
                    {t(isOpen ? batchesPage.open : batches.upcomingText)}
                </span>
                {batch.number && (
                    <span className="batch-row-number">
                        {t(batches.batchText)} {batch.number}
                    </span>
                )}
                <h2>
                    <SmartLink link={link}>{course.title}</SmartLink>
                </h2>
                <p>{t(course.mentor)}</p>
            </div>

            <ul className="batch-row-times">
                {batch.startDate && (
                    <li>
                        <i className="fa-regular fa-calendar"></i> {t(batches.startText)}: <b>{t(batch.startDate)}</b>
                    </li>
                )}
                {batch.time && (
                    <li>
                        <i className="fa-regular fa-clock"></i> {t(batch.time)}
                    </li>
                )}
                {batch.admissionEnds && (
                    <li>
                        <i className="fa-solid fa-hourglass-half"></i> {t(batches.lastDayText)}: <b>{t(batch.admissionEnds)}</b>
                    </li>
                )}
                {batch.seats && (
                    <li>
                        <i className="fa-solid fa-chair"></i> <b>{formatNumber(batch.seatsLeft)}</b>{' '}
                        {t(batches.seatsLeftText)}
                    </li>
                )}
            </ul>

            <div className="batch-row-book">
                <b>৳{formatNumber(price)}</b>
                {isOpen ? (
                    <Button onClick={book}>{t(batches.bookText)}</Button>
                ) : (
                    <Button link={link} color="outline">
                        {t(batches.closed.button)}
                    </Button>
                )}
            </div>
        </li>
    );
}
