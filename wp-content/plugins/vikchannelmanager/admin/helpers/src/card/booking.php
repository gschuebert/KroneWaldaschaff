<?php
/**
 * @package     VikChannelManager
 * @subpackage  com_vikchannelmanager
 * @author      E4J srl
 * @copyright   Copyright (C) 2026 E4J srl. All rights reserved.
 * @license     GNU General Public License version 2 or later
 * @link        https://e4jconnect.com - https://vikwp.com
 */

defined('ABSPATH') or die('No script kiddies please!');

/**
 * Card booking implementation.
 * 
 * @since   1.9.19
 */
class VCMCardBooking
{
    /** @var  array */
    protected array $channel;

    /** @var  array */
    protected array $otaBooking;

    /** @var  array */
    protected array $pmsBooking;

    /**
     * Class constructor will bind internal properties.
     * 
     * @param   array   $channel        The involved OTA channel details.
     * @param   array   $otaBooking     Raw OTA booking payload.
     * @param   array   $pmsBooking     Existing or newly created reservation record/details.
     * 
     * @throws  Exception
     */
    public function __construct(array $channel, array $otaBooking, array $pmsBooking)
    {
        if (empty($channel['uniquekey'])) {
            throw new Exception('Missing OTA channel ID.', 400);
        }

        if (empty($pmsBooking['id'])) {
            throw new Exception('Missing PMS booking ID.', 400);
        }

        // bind properties
        $this->channel    = $channel;
        $this->otaBooking = $otaBooking;
        $this->pmsBooking = $pmsBooking;
    }

    /**
     * Runs after storing a new OTA reservation. If allowed, schedules the automatic payment collection.
     * May also run after updating an existing OTA reservation (and eventually deleting previous schedule).
     * 
     * @param   ?int    $updateBid  Booking ID being updated or null.
     * 
     * @return  bool    True if the payment collection was scheduled.
     */
    public function schedulePaymentCollection(?int $updateBid = null)
    {
        if (!$this->autoCollectionEnabled()) {
            return false;
        }

        if (!$this->otaEligible()) {
            return false;
        }

        // for new OTA bookings, the VCC/CC details must be available
        if (!$updateBid && empty($this->otaBooking['info']['credit_card'])) {
            return false;
        }

        // determine the payment schedule date (check-in date by default)
        $checkinYmd  = $this->otaBooking['info']['checkin'] ?? '';
        $checkoutYmd = $this->otaBooking['info']['checkout'] ?? '';

        if (!$checkinYmd || !strtotime($checkinYmd)) {
            // invalid check-in date
            return false;
        }

        if ($checkoutYmd && strtotime($checkoutYmd) < time()) {
            // check-out date is in the past
            return false;
        }

        // determine the payment collection amount
        $amount = max(0, floatval($this->otaBooking['info']['total'] ?? 0));
        $commissions = abs(floatval($this->otaBooking['info']['commission_amount'] ?? 0));

        if (!$amount && $updateBid && !empty($this->pmsBooking['total'])) {
            $amount = (float) $this->pmsBooking['total'];
            $commissions = $commissions ?: $this->pmsBooking['cmms'] ?? 0;
        }

        if (!$amount) {
            // missing amount to collect
            return false;
        }

        if ($commissions && $commissions < $amount) {
            // gross model detected with inclusive commissions
            $amount -= $commissions;
        }

        // default payment collection date and time (check-in date)
        $dueDateYmd = date('Y-m-d 08:00:00', strtotime($checkinYmd));

        // access the apposite PMS model
        $schedulesModel = VBOModelPayschedules::getInstance();

        // build record to store
        $paySchedule = [
            'idorder'    => (int) $this->pmsBooking['id'],
            'fordt'      => JFactory::getDate($dueDateYmd)->toSql(),
            'amount'     => $amount,
            'status'     => 0,
            'created_on' => JFactory::getDate('now')->toSql(),
            'created_by' => 'Automatic Payment Scheduler',
        ];

        // trigger event to allow third-parties to overwrite the payment scheduling data
        VCMFactory::getPlatform()->getDispatcher()->trigger('onCardBookingSchedulePaymentCollection', [&$paySchedule, $updateBid, $this]);

        if (!$paySchedule) {
            // abort command
            return false;
        }

        if (!$schedulesModel->save($paySchedule)) {
            // an error occurred
            return false;
        }

        return true;
    }

    /**
     * Runs after updating an existing OTA reservation to (re-)schedule the payment collection.
     * 
     * @return  bool    True if the payment collection was (re-)scheduled.
     */
    public function updatePaymentCollection()
    {
        // access the apposite PMS model
        $schedulesModel = VBOModelPayschedules::getInstance();

        // attempt to get the previously scheduled payment collection
        $previous = $schedulesModel->getItem([
            'idorder' => (int) $this->pmsBooking['id'],
            'status'  => 0,
        ]);

        if (!$previous && empty($this->otaBooking['info']['credit_card'])) {
            // do not schedule any payment collection due to missing VCC/CC details
            return false;
        }

        if ($previous) {
            // delete previous schedule
            if (!method_exists($schedulesModel, 'delete')) {
                // do not proceed as VikBooking needs to be updated
                return false;
            }
            $schedulesModel->delete($previous->id);
        }

        // attempt to re-schedule the payment collection
        return $this->schedulePaymentCollection((int) $this->pmsBooking['id']);
    }

    /**
     * Runs after cancelling an existing OTA reservation to unschedule the payment collection.
     * 
     * @return  bool    True if the payment collection was unscheduled.
     */
    public function unschedulePaymentCollection()
    {
        // access the apposite PMS model
        $schedulesModel = VBOModelPayschedules::getInstance();

        // attempt to get the previously scheduled payment collection
        $previous = $schedulesModel->getItem([
            'idorder' => (int) $this->pmsBooking['id'],
            'status'  => 0,
        ]);

        if ($previous && method_exists($schedulesModel, 'delete')) {
            return (bool) $schedulesModel->delete($previous->id);
        }

        return false;
    }

    /**
     * Tells if the OTA booking source is eligible for scheduling
     * automatic payment collection through the CM upon retrieval.
     * 
     * @return  bool
     */
    public function otaEligible()
    {
        // list of eligible OTAs
        $eligibleOTAs = [
            VikChannelManagerConfig::EXPEDIA,
        ];

        // identify booking source
        $bookingSource = null;

        if (!empty($this->pmsBooking['channel'])) {
            $bookingSource = $this->pmsBooking['channel'];
        } elseif (!empty($this->otaBooking['info']['source'])) {
            $bookingSource = $this->otaBooking['info']['source'];
        }

        // identify channel unique key
        $uniqueKey = $this->channel['uniquekey'];

        // tell if the OTA is eligible
        $isEligible = in_array($uniqueKey, $eligibleOTAs);

        // trigger event to allow eligibility validation by third-parties
        VCMFactory::getPlatform()->getDispatcher()->trigger('onCardBookingCheckPaymentCollectionEligibility', [&$isEligible, $bookingSource, $this]);

        return (bool) $isEligible;
    }

    /**
     * Returns the current OTA channel details.
     * 
     * @return  array
     */
    public function getChannel()
    {
        return $this->channel;
    }

    /**
     * Returns the current OTA booking.
     * 
     * @return  array
     */
    public function getOtaBooking()
    {
        return $this->otaBooking;
    }

    /**
     * Sets the current OTA booking.
     * 
     * @param   array   $otaBooking     The OTA booking values to set.
     * 
     * @return  self
     */
    public function setOtaBooking(array $otaBooking)
    {
        $this->otaBooking = $otaBooking;

        return $this;
    }

    /**
     * Returns the current PMS booking.
     * 
     * @return  array
     */
    public function getPmsBooking()
    {
        return $this->pmsBooking;
    }

    /**
     * Sets the current PMS booking.
     * 
     * @param   array   $pmsBooking     The PMS booking values to set.
     * 
     * @return  self
     */
    public function setPmsBooking(array $pmsBooking)
    {
        $this->pmsBooking = $pmsBooking;

        return $this;
    }

    /**
     * Tells if the PMS assets are up to date.
     * 
     * @return  bool    True if supported.
     */
    protected function autoCollectionSupported()
    {
        return class_exists('VBOModelPayschedules');
    }

    /**
     * Tells if automatic payment collection is enabled in the PMS.
     * 
     * @return  bool    True if enabled.
     */
    protected function autoCollectionEnabled()
    {
        return VBOFactory::getConfig()->getBool('auto_payment_collection', false);
    }
}
