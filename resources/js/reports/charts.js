import { chartOption } from './chart-options.js';

const load = () => import('./echarts.js');

/** One chart on the page. It is drawn again when its figures or its width change. */
export function reportChart() {
    let drawing = null;
    let observer = null;
    let width = 0;
    let current = null;

    return {
        message: '',

        init() {
            observer = new ResizeObserver(() => {
                if (current && this.$refs.canvas.clientWidth !== width) this.draw();
            });
            observer.observe(this.$el);
        },

        destroy() {
            observer?.disconnect();
            drawing?.dispose();
        },

        show(chart) {
            // ECharts must not get Alpine's reactive copy.
            current = JSON.parse(JSON.stringify(chart));
            this.$nextTick(() => this.draw());
        },

        async draw() {
            const echarts = await load().catch(() => null);
            const canvas = this.$refs.canvas;
            if (!canvas?.isConnected) return;
            width = canvas.clientWidth;
            const option = echarts ? chartOption(current, width || 400) : 'The chart could not be loaded. Reload the page and try again.';
            this.message = typeof option === 'string' ? option : '';
            drawing?.dispose();
            drawing = null;
            if (this.message || !width) return;
            drawing = echarts.init(canvas, null, { renderer: 'svg' });
            drawing.setOption(option);
        },
    };
}

/** The charts as pictures for the printed page: [{ title, caption, svg | message }]. */
export async function chartPictures(charts, width, height) {
    if (!charts.length) return [];
    const echarts = await load();

    return charts.map(chart => {
        const option = chartOption(chart, width);
        if (typeof option === 'string') return { ...chart, message: option };
        const drawing = echarts.init(null, null, { renderer: 'svg', ssr: true, width, height });
        drawing.setOption(option);
        const svg = drawing.renderToSVGString();
        drawing.dispose();
        return { title: chart.title, caption: chart.caption, svg };
    });
}
