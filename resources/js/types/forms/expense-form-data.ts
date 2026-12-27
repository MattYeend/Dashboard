export interface ExpenseFormData {
    description: string;
    category: string;
    supplier_id: string;
    purchase_order_id: string;
    incurred_on: string;
    amount: string;
    tax_amount: string;
    currency: string;
    payment_method: string;
    is_reimbursable: boolean;
}

export interface ExpenseFormOptions {
    supplierOptions: { id: number; name: string }[];
    purchaseOrderOptions: { id: number; po_number: string }[];
    categories: Record<string, string>;
    paymentMethods: Record<string, string>;
    currencies: string[];
}
