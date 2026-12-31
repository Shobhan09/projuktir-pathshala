import { useState } from 'react';
import { useLanguage } from '../../../context/LanguageContext';
import { curriculum, pageText } from '../../../content/sections';
import { getCourseDetails, getFreeVideos } from '../../../utils/courses';
import { pauseOtherVideos } from '../../../utils/pauseOtherVideos';
import { twoDigits } from '../../../utils/dates';
import Collapse from '../../../components/Collapse/Collapse';
import ContentBlock from '../../../components/ContentBlock/ContentBlock';
import Lesson from './Lesson';
import './Curriculum.css';

export default function Curriculum({ course, onEnroll }) {
    const { t, formatNumber } = useLanguage();
    const { modules } = getCourseDetails(course);
    const freeVideos = getFreeVideos(course);
    const freeCount = Object.keys(freeVideos).length;

    const [openModules, setOpenModules] = useState([0]); // the first module is open at the start
    const [openLesson, setOpenLesson] = useState(null); // one lesson is open at a time
    const isAllOpen = openModules.length === modules.length;

    // The classes are divided over the modules, the last module gets the rest
    const classesInModule = Math.floor(course.classes / modules.length);
    const classesInLastModule = course.classes - classesInModule * (modules.length - 1);

    function toggleModule(index) {
        const isOpen = openModules.includes(index);
        setOpenModules(isOpen ? openModules.filter((item) => item !== index) : [...openModules, index]);
    }

    function toggleAll() {
        setOpenModules(isAllOpen ? [] : modules.map((module, index) => index));
    }

    function toggleLesson(number) {
        pauseOtherVideos();
        setOpenLesson(number === openLesson ? null : number);
    }

    return (
        <ContentBlock id="curriculum" icon="fa-solid fa-list-ol" title={t(curriculum.title)}>
            <div className="curriculum-info">
                <span>
                    {formatNumber(modules.length) + t(curriculum.modules)} ·{' '}
                    {formatNumber(course.classes) + t(pageText.classes)}
                    {freeCount > 0 && (
                        <>
                            {' '}
                            ·{' '}
                            <b className="free-videos">
                                <i className="fa-solid fa-circle-play"></i>{' '}
                                {formatNumber(freeCount) +
                                    t(freeCount === 1 ? curriculum.freeVideo : curriculum.freeVideos)}
                            </b>
                        </>
                    )}
                </span>
                <button type="button" className="open-all-button" onClick={toggleAll}>
                    {t(isAllOpen ? curriculum.closeAll : curriculum.openAll)}
                </button>
            </div>

            {modules.map((module, index) => (
                <Module
                    key={module.title}
                    module={module}
                    number={index + 1}
                    classes={index === modules.length - 1 ? classesInLastModule : classesInModule}
                    isOpen={openModules.includes(index)}
                    onClick={() => toggleModule(index)}
                >
                    {module.lessons.map((title, lessonIndex) => {
                        const video = freeVideos[`${index}.${lessonIndex}`];
                        const number = `${index + 1}.${lessonIndex + 1}`; // 2.1 = first lesson of module 2

                        return (
                            <Lesson
                                key={number}
                                title={title}
                                number={number}
                                video={video}
                                photo={course.image}
                                isFree={Boolean(video)}
                                isOpen={number === openLesson}
                                onClick={() => toggleLesson(number)}
                                onEnroll={onEnroll}
                            />
                        );
                    })}
                </Module>
            ))}
        </ContentBlock>
    );
}

function Module({ module, number, classes, isOpen, onClick, children }) {
    const { t, toDigits, formatNumber } = useLanguage();

    return (
        <div className={isOpen ? 'module open' : 'module'}>
            <button type="button" className="module-heading" aria-expanded={isOpen} onClick={onClick}>
                <span className="module-number">{toDigits(twoDigits(number))}</span>
                <span className="module-title">
                    <b>{module.title}</b>
                    <small>
                        {formatNumber(classes)} {t(curriculum.classes)}
                    </small>
                </span>
                <i className="fa-solid fa-chevron-down"></i>
            </button>

            <Collapse isOpen={isOpen}>
                <div className="lessons">{children}</div>
            </Collapse>
        </div>
    );
}
