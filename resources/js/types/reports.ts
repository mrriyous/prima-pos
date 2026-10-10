export type ReportDefinition = {
    slug: string;
    title: string;
    description: string;
    category: string;
    icon: string;
};

export type ReportKpi = {
    key: string;
    label: string;
    value: string;
    value_raw: number;
    icon: string;
    hint?: string | null;
};

export type ReportChart = {
    type: 'line' | 'bar';
    labels: string[];
    datasets: Array<{
        label: string;
        data: number[];
        color: string;
    }>;
};

export type ReportTable = {
    columns: Array<{
        key: string;
        label: string;
        align: 'left' | 'center' | 'right';
    }>;
    rows: Array<Record<string, string | number>>;
    note?: string | null;
};

export type ReportPayload = {
    meta: {
        from: string;
        to: string;
        period_label: string;
        location_id: number | null;
        location_label: string;
    };
    kpis: ReportKpi[];
    chart: ReportChart;
    table: ReportTable;
};
