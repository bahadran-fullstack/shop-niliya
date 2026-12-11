/** انواع مشترک فروشگاه شاپ نیلیا */

export interface Variant {
  id: number;
  name?: string;
  hex?: string;
  sku?: string;
}

export interface Review {
  name: string;
  rating: number;
  comment: string;
  date?: string;
}

export interface Product {
  id: number;
  slug: string;
  sku: string;
  name: string;
  category: string;
  brand: string;
  short_description?: string;
  description?: string;
  usage_guide?: string;
  warnings?: string;
  attributes?: { k: string; v: string }[];
  variants?: Variant[];
  price: number;
  sale_price?: number | null;
  stock_status: 'in_stock' | 'out_of_stock' | 'preorder';
  qty?: number;
  is_demo: boolean;
  is_featured?: boolean;
  is_bestseller?: boolean;
  rating?: { avg: number; count: number };
  image: string;
  thumb: string;
  created_at?: string;
  reviews?: Review[];
}

export interface Category {
  id: number;
  slug: string;
  name: string;
  description?: string;
  icon?: string;
}

export interface Brand {
  id: number;
  slug: string;
  name: string;
  description?: string;
}

export interface CartLine {
  product_id: number;
  slug: string;
  name: string;
  thumb: string;
  variant_id?: number | null;
  variant_name?: string | null;
  unit_price: number;
  qty: number;
}

export interface StoreData {
  categories: Category[];
  brands: Brand[];
  banners: { title: string; image: string; link: string; subtitle: string }[];
  products: Product[];
  shipping_methods: { id: number; name: string; description: string; cost: number; active: boolean }[];
  coupons: { code: string; type: 'percent' | 'fixed'; value: number; min_order_amount: number; max_discount: number; is_demo?: boolean }[];
  pages: Record<string, { title: string; html: string }>;
  faqs: { q: string; a: string }[];
  blog: BlogPost[];
  site: {
    title: string; tagline: string; manager: string; phone: string; whatsapp: string;
    instagram: string; bale: string; hours: string; shipping_scope: string; currency: string;
  };
}

export interface BlogPost {
  slug: string;
  title: string;
  excerpt: string;
  category: string;
  date: string;
  cover: string;
  html: string;
}
