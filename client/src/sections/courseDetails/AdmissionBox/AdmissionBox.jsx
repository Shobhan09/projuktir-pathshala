import { useLanguage } from '../../../context/LanguageContext';
import { batches } from '../../../content/sections';
import { getBatches, isSelfPaced } from '../../../utils/courses';
import { getOrdinal } from '../../../utils/ordinals';
import './AdmissionBox.css';

/* The batch of the chosen mode at the top of the page: when it starts, the times, the free seats and how long the
   admission goes on. A course without own batches shows no seats: the common ones are not counted */
export default function AdmissionBox({ course, mode }) {
    const { t, toDigits, formatNumber } = useLanguage();
    const { box } = batches;
    const list = isSelfPaced(course) ? [] : getBatches(course).filter(({ id }) => id === mode);
    const batch = list.find(({ status }) => status === 'open') ?? list[0];
    if (!batch) return null;

    const isOpen = batch.status === 'open';
    const hasSeats = batch.number && batch.seats;

    return (
        <div className="admission-box">
            <Item icon="fa-solid fa-calendar-check" title={t(box.start)}>
                {batch.startDate && (
                    <b className="admission-date">
                        {batch.startDay && <span>{t(batch.startDay)}</span>} {t(batch.startDate)}
                    </b>
                )}
            </Item>

            {batch.time && (
                <Item icon="fa-regular fa-clock" title={t(batch.title)}>
                    <b>{t(batch.time)}</b>
                </Item>
            )}

            {batch.support && (
                <Item icon="fa-solid fa-headset" title={t(batches.supportText)}>
                    {batch.support.map((time) => (
                        <b key={time.en}>{t(time)}</b>
                    ))}
                </Item>
            )}

            {hasSeats && (
                <Item icon="fa-solid fa-chair" title={t(box.seats)}>
                    <b className="admission-big">{t(box.seatsCount).replace('{count}', formatNumber(batch.seatsLeft))}</b>
                </Item>
            )}

            <Item icon="fa-solid fa-graduation-cap" title={t(batches[`${batch.status}Text`])} className={isOpen ? 'open' : 'closed'}>
                <b className={batch.place ? 'admission-big' : ''}>
                    {batch.place ? toDigits(t(box.batch).replace('{number}', t(getOrdinal(batch.place)))) : t(batch.name)}
                </b>
            </Item>

            {batch.admissionEnds && (
                <Item icon="fa-solid fa-hourglass-half" title={t(batches.lastDayText)}>
                    <b>{t(batch.admissionEnds)}</b>
                    {isOpen && batch.daysLeft !== undefined && (
                        <span className="admission-days">{describeDays(batch.daysLeft)}</span>
                    )}
                </Item>
            )}
        </div>
    );

    function describeDays(count) {
        if (count === 0) return t(box.lastDay);
        if (count === 1) return t(box.oneDayLeft);
        return t(box.daysLeft).replace('{count}', formatNumber(count));
    }
}

function Item({ icon, title, className = '', children }) {
    return (
        <div className={`admission-item ${className}`}>
            <span className="admission-title">
                <i className={icon}></i> {title}
            </span>
            {children}
        </div>
    );
}
