import { Link, router, usePage } from '@inertiajs/react';
import { LoaderCircle, LogIn, ShoppingCart } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { QuantityStepper } from '@/components/storefront/quantity-stepper';
import { Button } from '@/components/ui/button';
import { cartRequest, errorMessage } from '@/lib/cart-api';
import { cart, login } from '@/routes';
import { store } from '@/routes/api/customer/cart/items';
import type { Cart, PublicProductVariant } from '@/types';

/** Giới hạn số lượng một dòng giỏ, khớp CustomerCart::MAX_QUANTITY. */
const MAX_QUANTITY = 999;

/**
 * Chọn số lượng và thêm biến thể đang chọn vào giỏ (SCRUM-92).
 * Đặt key theo biến thể ở nơi dùng để số lượng về 1 khi đổi biến thể.
 */
export function AddToCart({
    variant,
}: {
    variant: PublicProductVariant | undefined;
}) {
    const { auth } = usePage().props;
    const signedIn = (auth.user as typeof auth.user | null) !== null;
    const stock = variant?.availableStock ?? 0;
    const [quantity, setQuantity] = useState(1);
    const [adding, setAdding] = useState(false);
    const [error, setError] = useState<string | null>(null);

    if (!signedIn) {
        return (
            <Button
                asChild
                className="h-11 rounded-full bg-kala-blue px-6 text-white hover:bg-kala-blue-hover"
            >
                <Link href={login()}>
                    <LogIn aria-hidden="true" />
                    Đăng nhập để mua hàng
                </Link>
            </Button>
        );
    }

    const add = async () => {
        if (!variant || adding) {
            return;
        }

        setAdding(true);
        setError(null);
        try {
            await cartRequest<Cart>(store.url(), 'POST', {
                variantId: variant.id,
                quantity,
            });
            router.flushAll();
            toast.success('Đã thêm sản phẩm vào giỏ hàng.', {
                action: {
                    label: 'Xem giỏ hàng',
                    onClick: () => router.visit(cart()),
                },
            });
        } catch (caught) {
            setError(errorMessage(caught));
        } finally {
            setAdding(false);
        }
    };

    return (
        <div className="space-y-2">
            <div className="flex flex-wrap items-center gap-3">
                <QuantityStepper
                    value={quantity}
                    max={Math.min(stock, MAX_QUANTITY)}
                    onChange={(value) => {
                        setQuantity(value);
                        setError(null);
                    }}
                    disabled={!variant || stock === 0 || adding}
                />
                <Button
                    type="button"
                    onClick={() => void add()}
                    disabled={!variant || stock === 0 || adding}
                    className="h-11 rounded-full bg-kala-blue px-6 text-white hover:bg-kala-blue-hover"
                >
                    {adding ? (
                        <LoaderCircle
                            className="animate-spin"
                            aria-hidden="true"
                        />
                    ) : (
                        <ShoppingCart aria-hidden="true" />
                    )}
                    {stock === 0 && variant
                        ? 'Hết hàng'
                        : adding
                          ? 'Đang thêm...'
                          : 'Thêm vào giỏ hàng'}
                </Button>
            </div>
            {error && (
                <p role="alert" className="text-sm text-rose-600">
                    {error}
                </p>
            )}
        </div>
    );
}
