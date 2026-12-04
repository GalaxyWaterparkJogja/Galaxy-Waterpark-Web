export interface ApiResponse<T> {
  success: boolean;
  message?: string;
  data: T;
  meta?: {
    currentPage?: number;
    lastPage?: number;
    perPage?: number;
    total?: number;
    total_approved?: number;
    average_rating?: number | null;
    limit?: number;
    returned?: number;
  };
}

export interface ApiErrorResponse {
  message: string;
  errors?: Record<string, string[]>;
}
