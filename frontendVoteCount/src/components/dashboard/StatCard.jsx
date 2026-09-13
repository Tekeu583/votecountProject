import PropTypes from 'prop-types';
import AnimatedItem from '../AnimatedItem';
export default function StatCard({
    title,
    value,
    icon: Icon,
    trend,
    className = '',
    delay = 50,
    color='bg-info/10',
    borderColor='primary'
}) {
    return (
        <AnimatedItem delay={delay}>
            <div className={`bg-white min-h-35 max-w-87.5 md:min-h-37.5 p-5 rounded-md shadow-md border-l-4 border-${borderColor} relative overflow-hidden flex flex-col`}>

                <div className="flex items-center gap-3">
                    {Icon && (<div className={`p-2 rounded-md bg-white text-primary shrink-0 ${color}`}>
                        <Icon size={18} />
                    </div>)}
                    <p className="text-sm text-dark font-semibold leading-tight line-clamp-2">
                        {title}
                    </p>
                </div>

                <div className="p-2 items-center flex justify-center + text-center">
                    <h2 className={`text-3xl font-bold text-right ${className}`}>
                        {value}
                    </h2>
                </div>

                {trend && (
                    <div className="absolute bottom-8 right-5 z-10">
                        <span className="text-xs text-success font-medium
                                    bg-success/10 px-3.5 py-1
                                    rounded-full whitespace-nowrap">
                            {trend}
                        </span>
                    </div>
                )}
            </div>
        </AnimatedItem>
    );
}

StatCard.propTypes = {
    title: PropTypes.string.isRequired,
    value: PropTypes.oneOfType([PropTypes.string, PropTypes.number]).isRequired,
    icon: PropTypes.elementType,
    trend: PropTypes.string,
    className: PropTypes.string,
    delay: PropTypes.number,
    color: PropTypes.string
};