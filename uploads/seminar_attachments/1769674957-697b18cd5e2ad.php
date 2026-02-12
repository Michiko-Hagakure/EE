<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class FundRequest extends Model {
    // You MUST add these fields or Laravel will block the save!
    protected $fillable = [
        'requester_name', 
        'amount', 
        'purpose', 
        'user_id', 
        'logistics', 
        'status'
    ];
}