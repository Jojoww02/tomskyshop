import { DropdownMenuGroup, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { type User } from '@/types';
import { Link } from '@inertiajs/react';
import { Crown, History, LogOut, TableProperties, UserRound, Wallet } from 'lucide-react';

interface UserMenuContentProps {
    user: User;
}

export function UserMenuContent({ user }: UserMenuContentProps) {
    const cleanup = useMobileNavigation();

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                {user.role !== 'admin' && (
                    <>
                        <DropdownMenuItem asChild className="lg:hidden">
                            <Link className="block w-full" href="/price-table" as="button" onClick={cleanup}>
                                <TableProperties className="mr-2" />
                                Daftar Harga
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem asChild className="lg:hidden">
                            <Link className="block w-full" href="/membership" as="button" onClick={cleanup}>
                                <Crown className="mr-2" />
                                Membership
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem asChild className="lg:hidden">
                            <Link className="block w-full" href="/wallet" as="button" onClick={cleanup}>
                                <Wallet className="mr-2" />
                                Wallet &amp; Gift Card
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem asChild className="lg:hidden">
                            <Link className="block w-full" href="/orders" as="button" onClick={cleanup}>
                                <History className="mr-2" />
                                Riwayat Pesanan
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuSeparator className="lg:hidden" />
                    </>
                )}
                <DropdownMenuItem asChild>
                    <Link className="block w-full" href={route('profile.edit')} as="button" prefetch onClick={cleanup}>
                        <UserRound className="mr-2" />
                        Profil
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link className="block w-full" method="post" href={route('logout')} as="button" onClick={cleanup}>
                    <LogOut className="mr-2" />
                    Log out
                </Link>
            </DropdownMenuItem>
        </>
    );
}
