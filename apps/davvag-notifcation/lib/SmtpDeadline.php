<?php
namespace davvag_notification;

/** A total deadline, rather than a fresh full timeout per SMTP command. */
final class SmtpDeadline extends \PHPMailer\PHPMailer\SMTP {
    public bool $dataEntered=false;
    public function __construct(private readonly float $deadline){}
    private function remaining(): int {$seconds=(int)floor($this->deadline-microtime(true));if($seconds<1)throw new \RuntimeException('smtp_deadline');return min(5,$seconds);}
    public function connect($host,$port=null,$timeout=30,$options=[]){return parent::connect($host,$port,min($timeout,$this->remaining()),$options);}
    public function client_send($data,$command=''){$left=$this->remaining();if(is_resource($this->smtp_conn))stream_set_timeout($this->smtp_conn,$left);return parent::client_send($data,$command);}
    protected function get_lines(){$this->Timeout=$this->remaining();$this->Timelimit=$this->Timeout;return parent::get_lines();}
    public function data($msg_data){$this->remaining();$this->dataEntered=true;return parent::data($msg_data);}
}
