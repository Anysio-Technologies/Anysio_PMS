// Only the parts of ECharts that reports draw with. Loaded on demand by ./charts, never import it from app.js.
import { init, use } from 'echarts/core';
import { BarChart, FunnelChart, HeatmapChart, LineChart, PieChart, RadarChart, SunburstChart, TreemapChart } from 'echarts/charts';
import { AriaComponent, GridComponent, LegendComponent, RadarComponent, TooltipComponent, VisualMapComponent } from 'echarts/components';
import { SVGRenderer } from 'echarts/renderers';

use([BarChart, FunnelChart, HeatmapChart, LineChart, PieChart, RadarChart, SunburstChart, TreemapChart,
    AriaComponent, GridComponent, LegendComponent, RadarComponent, TooltipComponent, VisualMapComponent, SVGRenderer]);

export { init };
