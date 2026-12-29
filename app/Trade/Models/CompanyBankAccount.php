<?php

namespace App\Trade\Models;

class CompanyBankAccount extends TradeModel
{
    protected $table = 'trade_company_bank_accounts';

    protected $fillable = ['company_id', 'bank_name', 'iban', 'account_name', 'currency', 'verified_at', 'status'];

}
