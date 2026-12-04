import * as React from "react";
import {
    ChevronLeftIcon,
    ChevronRightIcon,
    SearchIcon,
} from "lucide-react";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui/table";

export interface ReportTableColumn<T> {
    key: string;
    header: string;
    align?: "left" | "right";
    render: (row: T) => React.ReactNode;
}

interface ReportTableProps<T> {
    data: T[];
    columns: ReportTableColumn<T>[];
    getRowKey: (row: T) => string | number;
    searchPlaceholder?: string;
    searchableText?: (row: T) => string;
    emptyMessage?: string;
    pageSize?: number;
}

export function ReportTable<T>({
    data,
    columns,
    getRowKey,
    searchPlaceholder = "Filter records...",
    searchableText,
    emptyMessage = "No records match the selected filters.",
    pageSize = 10,
}: ReportTableProps<T>) {
    const [searchQuery, setSearchQuery] = React.useState("");
    const [page, setPage] = React.useState(1);

    const filteredData = React.useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q || !searchableText) {
            return data;
        }
        return data.filter((row) => searchableText(row).toLowerCase().includes(q));
    }, [data, searchQuery, searchableText]);

    const totalPages = Math.max(1, Math.ceil(filteredData.length / pageSize));
    const currentPage = Math.min(page, totalPages);

    React.useEffect(() => {
        setPage(1);
    }, [searchQuery, data]);

    const paginatedRows = React.useMemo(() => {
        const start = (currentPage - 1) * pageSize;
        return filteredData.slice(start, start + pageSize);
    }, [filteredData, currentPage, pageSize]);

    return (
        <div className="flex flex-col gap-3">
            {searchableText && (
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="relative w-full max-w-xs">
                        <SearchIcon
                            className="size-4 text-muted-foreground absolute left-2.5 top-1/2 -translate-y-1/2"
                            strokeWidth={1.5}
                        />
                        <Input
                            type="search"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder={searchPlaceholder}
                            className="pl-8 h-8 text-xs"
                        />
                    </div>
                    <span className="text-xs text-muted-foreground tabular-nums">
                        {filteredData.length}{" "}
                        {filteredData.length === 1 ? "record" : "records"}
                    </span>
                </div>
            )}

            <div className="overflow-x-auto rounded-lg border border-border">
                <Table>
                    <TableHeader className="bg-muted/50">
                        <TableRow>
                            {columns.map((col) => (
                                <TableHead
                                    key={col.key}
                                    className={`text-xs font-medium text-muted-foreground py-2.5 whitespace-nowrap ${
                                        col.align === "right" ? "text-right" : "text-left"
                                    }`}
                                >
                                    {col.header}
                                </TableHead>
                            ))}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {paginatedRows.length > 0 ? (
                            paginatedRows.map((row) => (
                                <TableRow
                                    key={getRowKey(row)}
                                    className="hover:bg-muted/30 transition-colors"
                                >
                                    {columns.map((col) => (
                                        <TableCell
                                            key={col.key}
                                            className={`py-2.5 text-xs ${
                                                col.align === "right"
                                                    ? "text-right tabular-nums"
                                                    : "text-left"
                                            }`}
                                        >
                                            {col.render(row)}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))
                        ) : (
                            <TableRow>
                                <TableCell
                                    colSpan={columns.length}
                                    className="h-24 text-center text-xs text-muted-foreground"
                                >
                                    {emptyMessage}
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
            </div>

            {totalPages > 1 && (
                <div className="flex items-center justify-between text-xs text-muted-foreground">
                    <span className="tabular-nums">
                        Page {currentPage} of {totalPages}
                    </span>
                    <div className="flex items-center gap-1.5">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={currentPage <= 1}
                            onClick={() => setPage((p) => Math.max(1, p - 1))}
                            className="h-7 px-2.5 text-xs"
                        >
                            <ChevronLeftIcon className="size-3.5 mr-1" />
                            Previous
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={currentPage >= totalPages}
                            onClick={() =>
                                setPage((p) => Math.min(totalPages, p + 1))
                            }
                            className="h-7 px-2.5 text-xs"
                        >
                            Next
                            <ChevronRightIcon className="size-3.5 ml-1" />
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}
