import { useLanguage } from '../../../context/LanguageContext';
import { overview } from '../../../content/sections';
import { getCourseDetails, getFreeVideos } from '../../../utils/courses';
import ContentBlock from '../../../components/ContentBlock/ContentBlock';
import IconBox from '../../../components/IconBox/IconBox';
import ToolLogo from '../../../components/ToolLogo/ToolLogo';
import VideoPlayer from '../../../components/VideoPlayer/VideoPlayer';
import About from './About';
import './Overview.css';

export default function Overview({ course }) {
    const { t } = useLanguage();
    const details = getCourseDetails(course);
    const video = course.video || Object.values(getFreeVideos(course))[0]; // without its own: a free class

    return (
        <ContentBlock id="overview" icon="fa-solid fa-circle-play" title={t(overview.title)}>
            {video ? (
                <VideoPlayer
                    className="overview-video"
                    video={video}
                    photo={course.image}
                    title={t(overview.title)}
                    tag={t(overview.videoTag)}
                >
                    <span className="overview-video-text">
                        <b>{course.title}</b>
                        <small>{t(overview.videoText)}</small>
                    </span>
                </VideoPlayer>
            ) : (
                <img className="overview-video overview-photo" src={course.image} alt="" loading="lazy" />
            )}

            {details.about && <About pieces={t(details.about)} />}

            <h2 className="line-above">
                <i className="fa-solid fa-lightbulb"></i>
                {t(overview.learnTitle)}
            </h2>
            <ul className="learn-list">
                {details.learn.map((item, index) => (
                    <li key={index}>
                        <i className="fa-solid fa-circle-check"></i>
                        {t(item)}
                    </li>
                ))}
            </ul>

            <div className="benefits">
                {overview.benefits.map((benefit) => (
                    <div key={benefit.icon} className="benefit">
                        <IconBox icon={benefit.icon} color={benefit.color} />
                        <div>
                            <b>{t(benefit.title)}</b>
                            <small>{t(benefit.text)}</small>
                        </div>
                    </div>
                ))}
            </div>

            {details.tools.length > 0 && <p className="tools-title">{t(overview.toolsTitle)}</p>}
            <div className="tools">
                {details.tools.map((tool) => (
                    <span key={tool}>
                        <ToolLogo name={tool} />
                        {tool}
                    </span>
                ))}
            </div>
        </ContentBlock>
    );
}
